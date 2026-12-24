<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Enums\CrmEntity;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Services\MicrosoftGraphMailService;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\RunMessage;
use Relaticle\Sequences\Models\SequenceSignal;
use Relaticle\Sequences\Models\SequenceVersion;
use Relaticle\Sequences\Models\TriggerSwitch;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

final readonly class ProcessSignal
{
    public function __construct(private ActAsSystem $system, private CloseReminder $close, private ProcessDeliveryReport $reports, private CancelRunMail $cancel, private EvaluateTrigger $entry) {}

    public function execute(string $workspaceId, string $signalId): void
    {
        $workspace = Workspace::query()->find($workspaceId);
        if (! $workspace) {
            return;
        }

        SequenceSignal::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspaceId)
            ->whereNull('processed_at')->whereKey($signalId)->increment('attempts', 1, ['attempted_at' => now()]);
        $this->system->execute($workspace, function () use ($workspace, $signalId): void {
            DB::transaction(function () use ($workspace, $signalId): void {
                $signal = SequenceSignal::query()->where('workspace_id', $workspace->id)->whereNull('processed_at')->lockForUpdate()->find($signalId);
                if (! $signal) {
                    return;
                }

                if ($signal->kind === SequenceSignal::BOUNCE) {
                    $this->reports->execute($workspace, $signal);
                    $signal->update(['processed_at' => now()]);

                    return;
                }
                if ($signal->kind === SequenceSignal::ENTRY) {
                    $this->enter($signal);
                    $signal->update(['processed_at' => now()]);

                    return;
                }
                $exit = Enrollment::EXITS[$signal->kind];
                [$ids, $doubt] = match ($signal->kind) {
                    SequenceSignal::REPLY => $this->replied($signal),
                    SequenceSignal::MEETING => $this->met($signal),
                    default => [$this->moved($signal), null],
                };
                foreach ($ids as $id) {
                    $this->apply($workspace, $signal, $id, $exit, $doubt);
                }
                $signal->update(['processed_at' => now()]);
            });
        });
    }

    private function enter(SequenceSignal $signal): void
    {
        $versions = SequenceVersion::query()->whereIn('id', TriggerSwitch::query()->live()->where('entity', $signal->data['entity'])
            ->where('event', $signal->data['event'])->select('version_id'))->orderBy('id')->get();
        foreach ($versions as $version) {
            $this->entry->execute($signal, $version);
        }
    }

    /** @return array{list<string>, ?string} */
    private function replied(SequenceSignal $signal): array
    {
        $data = $signal->data;
        // Locking the candidates first makes this read wait for a link that is being committed to one of them.
        $candidates = Enrollment::query()->whereNull('ended_at')->where('address', $data['from'])->where('created_at', '<=', $signal->occurred_at)
            ->orderBy('id')->lockForUpdate()->pluck('run_id', 'id');
        $linked = static fn (bool $adopted): array => array_values($candidates->intersect(RunMessage::query()->whereIn('run_id', $candidates->values())
            ->whereIn('email_id', Email::query()->select('id')
                ->where('workspace_id', $signal->workspace_id)->where('connected_account_id', $data['account_id'])
                ->where('direction', EmailDirection::OUTBOUND)->where('sent_at', '<', $signal->occurred_at)
                ->when(
                    $adopted,
                    static fn (Builder $mail): Builder => $mail->where('thread_id', $data['thread_id']),
                    static fn (Builder $mail): Builder => $mail->where('thread_id', 'like', MicrosoftGraphMailService::PENDING_THREAD_ID_PREFIX.'%'),
                ))->pluck('run_id'))->keys()->all());

        $ids = $linked(true);
        if ($ids === []) {
            return [$linked(false), 'conversation'];
        }

        return [$ids, match (true) {
            $data['automatic'] => 'automatic',
            count($ids) > 1 => 'ambiguous',
            default => null,
        }];
    }

    /** @return array{list<string>, ?string} */
    private function met(SequenceSignal $signal): array
    {
        $ids = array_values(Enrollment::query()->whereNull('ended_at')->where('owner_id', $signal->data['owner_id'])
            ->whereIn('address', $signal->data['attendees'])->where('created_at', '<=', $signal->occurred_at)->with('run')->orderBy('id')->get()
            ->filter(static fn (Enrollment $row): bool => $row->definition()->exitOnMeeting)->pluck('id')->all());

        return [$ids, count($ids) > 1 ? 'ambiguous' : null];
    }

    /** @return list<string> */
    private function moved(SequenceSignal $signal): array
    {
        return array_values(Enrollment::query()->whereNull('ended_at')->where('target_type', CrmEntity::Opportunity->value)
            ->where('target_id', $signal->data['opportunity_id'])->where('created_at', '<=', $signal->occurred_at)->with('run')->orderBy('id')->get()
            ->filter(static fn (Enrollment $row): bool => $row->run_id !== ($signal->data['run_id'] ?? null) && in_array($signal->data['to'], $row->definition()->exitStages, true))->pluck('id')->all());
    }

    private function apply(Workspace $workspace, SequenceSignal $signal, string $enrollmentId, string $exit, ?string $doubt): void
    {
        $row = Enrollment::query()->whereNull('ended_at')->lockForUpdate()->find($enrollmentId);
        $run = $row?->run()->lockForUpdate()->first();
        $key = "signal:$signal->id";
        if (! $row || ! $run || $run->events()->where('event_key', $key)->exists()) {
            return;
        }

        $row->setRelation('run', $run);
        $step = $run->step_id;
        // An exit, or a pause until its owner has decided, takes back mail that has not been handed over.
        $this->cancel->execute($run);
        if ($doubt === null) {
            $this->cancelReminder($workspace, $row);
            $row->end($exit);
        } else {
            $run->suspend("match:$signal->id");
        }
        $run->events()->create([
            'workspace_id' => $workspace->id, 'step_id' => $step, 'event_key' => $key, 'actor_id' => $signal->actor_id, 'source' => $signal->source,
            'reason' => $doubt === null ? $exit : 'match', 'detail' => $doubt, 'occurred_at' => now(),
        ]);
    }

    private function cancelReminder(Workspace $workspace, Enrollment $row): void
    {
        $owner = User::query()->memberOf($workspace)->find($row->owner_id);
        try {
            throw_unless($owner, AuthorizationException::class);
            $owner->forceFill(['current_workspace_id' => $workspace->id])->setRelation('currentWorkspace', $workspace);
            Auth::guard('web')->setUser($owner);
            DB::transaction(fn () => Context::scope(fn () => $this->close->execute($owner, $row, false), hidden: [ChangeEnrollment::class => $row->run_id]));
        } catch (Throwable $e) {
            report_unless($e instanceof AuthorizationException || $e instanceof ValidationException || $e instanceof HttpException, $e);
            $row->reminders()->whereNull('closed_at')->where('step_id', $row->run->step_id)->update(['closed_at' => now(), 'cancellation_pending' => true]);
        }
    }
}

<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Enums\CrmEntity;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Relaticle\Sequences\Execution\Models\Run;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Models\SequenceSignal;
use Relaticle\Sequences\Models\SequenceVersion;
use Relaticle\Sequences\Models\TriggerSwitch;
use Relaticle\Sequences\Notifications\ReplyReceivedNotification;

final readonly class ProcessSignal
{
    public function __construct(
        private ActAsSystem $system,
        private ProcessDeliveryReport $reports,
        private EvaluateTrigger $entry,
        private LinkSentEmail $sent,
        private MatchReply $replies,
        private CancelRunMail $cancel,
        private EndRun $end,
    ) {}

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

                match ($signal->kind) {
                    SequenceSignal::BOUNCE => $this->reports->execute($workspace, $signal),
                    SequenceSignal::ENTRY => $this->enter($signal),
                    SequenceSignal::SENT => $this->sent->execute($workspace, $signal),
                    default => $this->decide($workspace, $signal, Enrollment::EXITS[$signal->kind]),
                };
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

    private function decide(Workspace $workspace, SequenceSignal $signal, string $exit): void
    {
        $doubts = match ($signal->kind) {
            SequenceSignal::REPLY => $this->replies->execute($signal),
            SequenceSignal::MEETING => $this->met($signal),
            default => $this->moved($signal),
        };
        foreach ($doubts as $id => $doubt) {
            $this->apply($workspace, $signal, $exit, $id, $doubt);
        }
    }

    /** @return array<string, ?string> */
    private function met(SequenceSignal $signal): array
    {
        $ids = Enrollment::query()->whereNull('ended_at')->where('owner_id', $signal->data['owner_id'])
            ->whereIn('address', $signal->data['attendees'])->where('created_at', '<=', $signal->occurred_at)->with('run')->orderBy('id')->get()
            ->filter(static fn (Enrollment $row): bool => $row->definition()->exitOnMeeting)->pluck('id')->all();

        return array_fill_keys($ids, count($ids) > 1 ? 'ambiguous' : null);
    }

    /** @return array<string, null> */
    private function moved(SequenceSignal $signal): array
    {
        return array_fill_keys(Enrollment::query()->whereNull('ended_at')->where('target_type', CrmEntity::Opportunity->value)
            ->where('target_id', $signal->data['opportunity_id'])->where('created_at', '<=', $signal->occurred_at)->with('run')->orderBy('id')->get()
            ->filter(static fn (Enrollment $row): bool => $row->run_id !== ($signal->data['run_id'] ?? null) && in_array($signal->data['to'], $row->definition()->exitStages, true))->pluck('id')->all(), null);
    }

    private function apply(Workspace $workspace, SequenceSignal $signal, string $exit, string $enrollmentId, ?string $doubt): void
    {
        $row = Enrollment::query()->lockForUpdate()->find($enrollmentId);
        $run = $row?->run()->lockForUpdate()->first();
        if (! $row || ! $run || ($row->ended_at !== null && ($signal->kind !== SequenceSignal::REPLY || $run->state !== 'finished'))) {
            return;
        }
        $row->setRelation('run', $run);
        $key = "signal:$signal->id";
        $asked = $run->events()->where('event_key', $key)->first();
        // A reply the owner was asked about is read again when its sent email is found, and only a clear answer changes anything.
        if ($asked && ($doubt !== null || $asked->reason !== 'match' || $run->events()->dismissing($asked->id)->exists())) {
            return;
        }

        $event = ['event_key' => $asked ? "$key:found" : $key, 'source' => $signal->source, 'actor_id' => $signal->actor_id];
        $back = $doubt === MatchReply::AUTOMATIC ? $this->back($signal, $row) : null;
        if ($doubt === null) {
            $this->exit($workspace, $signal, $exit, $row, $event);
        } elseif (! $back instanceof CarbonImmutable) {
            $this->cancel->execute($run);
            $run->ask($signal->id);
            $this->record($row, [...$event, 'reason' => 'match', 'detail' => $doubt]);
        } elseif ($back->isFuture() && $row->pendingSignal() === null && ($run->state !== 'paused' || $row->awayUntil() !== null)) {
            // An open question stays open, and a run that a person paused stays with that person.
            $this->cancel->execute($run);
            $run->suspend(Run::AWAY.$signal->id, $back);
            $this->record($row, [...$event, 'reason' => 'away', 'detail' => $signal->data['returns_on']]);
        }
    }

    /** @param array{event_key: string, source: string, actor_id: ?string} $event */
    private function exit(Workspace $workspace, SequenceSignal $signal, string $exit, Enrollment $row, array $event): void
    {
        if ($row->ended_at !== null) {
            $row->run->transition($exit);
            $this->record($row, [...$event, 'reason' => $exit]);
        } else {
            $this->end->execute($workspace, $row, $exit, [...$event, 'reason' => $exit]);
        }
        if ($signal->kind === SequenceSignal::REPLY) {
            User::query()->memberOf($workspace)->find($row->owner_id)
                ?->notify(new ReplyReceivedNotification($row, Sequence::query()->findOrFail($row->sequence_id)));
        }
    }

    /** @param array<string, ?string> $event */
    private function record(Enrollment $row, array $event): void
    {
        $row->run->events()->create(['workspace_id' => $row->workspace_id, 'step_id' => $row->run->step_id, 'occurred_at' => now(), ...$event]);
    }

    // The day after the return date an automatic reply names, on the calendar of the sequence.
    private function back(SequenceSignal $signal, Enrollment $row): ?CarbonImmutable
    {
        return $signal->data['returns_on'] === null ? null
            : Date::parse($signal->data['returns_on'], $row->definition()->timezone)->toImmutable()->addDay()->utc();
    }
}

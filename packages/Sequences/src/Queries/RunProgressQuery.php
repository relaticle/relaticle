<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Queries;

use App\Models\Scopes\WorkspaceScope;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Relaticle\EmailIntegration\EmailIntegrationServiceProvider;
use Relaticle\EmailIntegration\Enums\EmailCreationSource;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\Meeting;
use Relaticle\Sequences\Data\AutomationHold;
use Relaticle\Sequences\Data\Conversation;
use Relaticle\Sequences\Data\Definition;
use Relaticle\Sequences\Data\PreparedStep;
use Relaticle\Sequences\Data\Step;
use Relaticle\Sequences\Data\StepFiles;
use Relaticle\Sequences\Data\VariableContext;
use Relaticle\Sequences\Execution\Models\RunEvent;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\RunMessage;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Models\SequenceMessage;
use Relaticle\Sequences\Models\SequenceSignal;
use Relaticle\Sequences\Models\SequenceVersion;
use Relaticle\Sequences\Timing\StepSchedule;

final readonly class RunProgressQuery
{
    public function __construct(
        private EnrollmentPreviewQuery $previews,
        private StageOptionsQuery $stages,
        private DeliveryQuery $delivery,
        private StepSchedule $schedule,
        private RecordChangesQuery $changes,
        private ConversationQuery $conversation,
    ) {}

    /** @return list<string> */
    public function forRecord(User $user, Model $record): array
    {
        if ($user->cannot('viewAny', Sequence::class)) {
            return [];
        }
        $query = Enrollment::query()->visibleTo($user);
        if ($record instanceof Task) {
            $query->whereHas('reminders', static fn (Builder $links): Builder => $links
                ->where('task_id', $record->id)
                ->where(static fn (Builder $link): Builder => $link->whereNull('closed_at')->orWhere('cancellation_pending', true)));
        } else {
            $query->whereNull('ended_at')->involving($record->getKey());
        }

        return array_values($query->whereRelation('run', 'state', '!=', 'pending')->pluck('id')->all());
    }

    /** @return list<string> who runs the sequences this record is in and this member cannot see, so two people do not write to one person */
    public function hiddenOn(User $user, Model $record): array
    {
        if ($user->cannot('viewAny', Sequence::class)) {
            return [];
        }
        $owners = Enrollment::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $user->currentWorkspace->id)->withLiveTarget()
            ->whereNull('ended_at')->involving($record->getKey())
            ->whereRelation('run', 'state', '!=', 'pending')
            ->whereNotIn('id', Enrollment::query()->visibleTo($user)->select('sequence_enrollments.id'))->orderBy('id')->pluck('owner_id');
        $names = User::query()->inWorkspace($user->currentWorkspace->id)->whereKey($owners->filter()->all())->pluck('name', 'id');

        return array_values($owners->map(static fn (?string $id): string => (string) ($names[$id] ?? __('sequences::sequences.former_member')))->all());
    }

    /** @return array<string, mixed> */
    public function forUser(User $user, Enrollment $enrollment): array
    {
        $workspaceId = $user->currentWorkspace->id;
        $bound = static function (Relation $relation) use ($workspaceId): void {
            $relation->getQuery()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspaceId);
        };
        $row = Enrollment::query()->visibleTo($user)->with(['run' => $bound, 'run.steps' => $bound, 'run.events' => $bound])->findOrFail($enrollment->id);
        $version = SequenceVersion::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspaceId)
            ->where('sequence_id', $row->sequence_id)->findOrFail($row->run->version_id);
        $steps = Conversation::steps($version->definition, $row->input()->steps($version->definition));
        $members = User::query()->inWorkspace($workspaceId)
            ->whereKey(array_filter([$row->owner_id, ...array_values($row->assignments ?? []), ...array_column($steps, 'assigneeId'), ...$row->run->events->pluck('actor_id')]))
            ->pluck('name', 'id');

        $prepared = array_filter(array_map(
            fn (array $stored, string $stepId): ?PreparedStep => isset($stored['revision']) ? $this->conversation->shown($user, PreparedStep::fromArray($stepId, $stored)) : null,
            $row->prepared ?? [], array_keys($row->prepared ?? []),
        ));
        $prepared = array_column($prepared, null, 'stepId');
        $target = $row->target;
        $canPreview = ! $row->ended_at && count($prepared) < count($steps) && $target && $user->can('view', $target) && (! $row->recipient || $user->can('view', $row->recipient));

        return [
            ...$this->activity($user, $row, $prepared, $members, $version->definition->timezone),
            'away' => $row->awayUntil(),
            'prepared' => $prepared,
            'files' => StepFiles::ofRun($row->id),
            'previews' => $canPreview ? array_diff_key($this->previews->personalized($user, VariableContext::forRun(
                $row, User::query()->inWorkspace($workspaceId)->find($row->owner_id), $version->definition->timezone, $steps,
            ), $steps)[0], $prepared) : [],
            'message' => $this->message($user, $row, $prepared, $version->definition),
            'hold' => $row->heldStep(),
            'change' => $this->change($user, $row, $steps, $version->definition->timezone),
            'writes' => array_map(fn (Step $step): array => $this->changes->listed($workspaceId, $step, $version->definition->timezone),
                array_filter(array_column($steps, null, 'id'), static fn (Step $step): bool => $step->kind === 'update')),
            'automation' => $row->automationHold(),
            'automationText' => $row->automationHoldText(),
            'recovery' => $row->automationHold() === null ? null : AutomationHold::recovery($row->automationHold()),
            'overlaps' => $row->run->state === 'pending' ? $this->overlaps($user, $row) : [],
            'wait' => $row->waitReason(),
            'suppressed' => $this->delivery->suppressed($workspaceId, [$row->address]) !== [],
            'state' => $row->run->state,
            'currentStep' => $row->run->step_id,
            'expectedEvent' => $row->run->expected_event,
            'wakeAt' => $row->run->wake_at,
            'version' => $version->ordinal,
            'zone' => $version->definition->timezone,
            'members' => $members,
            'events' => $row->run->events->sortBy(static fn (RunEvent $event): array => [$event->occurred_at->format('YmdHi'), $event->id]),
            'steps' => $steps,
            'dates' => $row->run->steps->keyBy('step_id'),
            'canResolve' => $row->decidedBy($user),
            'exit' => SequenceReportQuery::exit($row),
            'cause' => $this->cause($row),
            'next' => $this->next($row, $steps, $members, $version->definition->timezone),
        ];
    }

    /** @return ?string what the member wrote when they stopped or paused the run, or why the run paused itself */
    private function cause(Enrollment $row): ?string
    {
        $event = $row->run->events->sortBy('id')->last(static fn (RunEvent $event): bool => in_array($event->reason, match ($row->run->state) {
            'stopped' => ['stopped'],
            'paused' => ['paused', 'departed', 'held', 'send_cancelled', 'away', 'resumed'],
            default => [],
        }, true));

        return match ($event?->reason) {
            'stopped', 'paused' => filled($event->detail) ? __('sequences::work.reason').': '.$event->detail : null,
            'departed', 'held', 'send_cancelled' => (string) __("sequences::progress.$event->reason"),
            default => null,
        };
    }

    /** @return list<array{id: string, sequence_id: string, name: string}> the earlier open runs that hold this person or address, one per sequence */
    private function overlaps(User $user, Enrollment $row): array
    {
        if ($row->recipient_id === null && $row->address === null) {
            return [];
        }
        $runs = Enrollment::query()->visibleTo($user)->whereNull('ended_at')->where('sequence_enrollments.id', '<', $row->id)
            ->where(static fn (Builder $query): Builder => $query
                ->when($row->recipient_id, static fn (Builder $query, string $id): Builder => $query->orWhere('recipient_id', $id))
                ->when($row->address, static fn (Builder $query, string $address): Builder => $query->orWhere('address', $address)))
            ->orderBy('id')->pluck('id', 'sequence_id');
        $names = Sequence::query()->visibleTo($user)
            ->whereKey($runs->keys()->all())->orderBy('name')->pluck('name', 'id');

        return array_values($names->map(static fn (string $name, string $id): array => ['id' => (string) $runs[$id], 'sequence_id' => $id, 'name' => $name])->all());
    }

    /**
     * @param  list<Step>  $steps
     * @param  Collection<string, string>  $members
     */
    private function next(Enrollment $row, array $steps, Collection $members, string $zone): ?string
    {
        $step = Arr::first($steps, static fn (Step $step): bool => $step->id === $row->run->step_id);
        if ($row->ended_at !== null || ! $step instanceof Step) {
            return null;
        }
        $former = __('sequences::sequences.former_member');
        if ($row->awayUntil() instanceof CarbonImmutable) {
            return __('sequences::endings.away', ['date' => $this->day($row->awayUntil(), $zone)]);
        }

        return __('sequences::report.next.'.$row->progressState(), [
            'owner' => $members[$row->owner_id] ?? $former,
            'assignee' => $members[$row->assignee($step)] ?? $former,
        ]);
    }

    /**
     * @param  list<Step>  $steps
     * @return array{stepId: string, fields: list<array<string, mixed>>, seen: string, canConfirm: bool}|null
     */
    private function change(User $user, Enrollment $row, array $steps, string $zone): ?array
    {
        if ($row->automationHold() !== AutomationHold::CHANGE_CONFLICT) {
            return null;
        }
        $step = Arr::first($steps, static fn (Step $step): bool => $step->id === $row->run->step_id);
        $target = $row->target;
        if (! $step instanceof Step || ! $target instanceof Model || $user->cannot('view', $target)) {
            return null;
        }
        $compared = $this->changes->compare($target, $step, $row->field_values, $zone);

        return ['stepId' => $step->id, 'fields' => $compared['fields'], 'seen' => $compared['seen'],
            'canConfirm' => $row->decidedBy($user)];
    }

    /**
     * @param  array<string, PreparedStep>  $prepared
     * @param  Collection<string, string>  $members
     * @return array{details: array<string, ?string>, found: array<string, string>, kinds: array<string, string>, match: ?array{id: string, kind: string, doubt: string, detail: ?string, canDecline: bool}, messages: list<array<string, mixed>>}
     */
    private function activity(User $user, Enrollment $row, array $prepared, Collection $members, string $zone): array
    {
        $workspace = $user->currentWorkspace;
        $events = $row->run->events->keyBy('id');
        $about = $events->map(static fn (RunEvent $event): ?string => $event->signalId())->filter();
        $signals = SequenceSignal::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspace->id)
            ->whereKey($about->unique()->values()->all())->get()->keyBy('id');
        $synced = EmailIntegrationServiceProvider::enabled();
        $links = $synced ? RunMessage::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspace->id)
            ->where('run_id', $row->run_id)->orderBy('id')->pluck('email_id') : collect();
        $emails = $synced ? Email::query()->where('workspace_id', $workspace->id)->with('connectedAccount')
            ->whereKey([...$links, ...$signals->pluck('data.email_id')->filter()])->get()->keyBy('id') : collect();
        $mail = $emails->map(fn (Email $email): ?array => $this->mail($user, $email));
        $details = [];
        $kinds = [];
        foreach ($about as $id => $signalId) {
            $signal = $signals[$signalId] ?? null;
            if (! $signal instanceof SequenceSignal) {
                continue;
            }
            $kinds[$id] = $signal->kind;
            $details[$id] = match ($signal->kind) {
                SequenceSignal::REPLY => $mail[$signal->data['email_id']]['subject'] ?? null,
                SequenceSignal::MEETING => $synced ? $this->meeting($user, $signal->data['meeting_id']) : null,
                SequenceSignal::BOUNCE => $mail[$signal->data['email_id']]['subject'] ?? null,
                default => $row->target && $user->can('view', $row->target) ? $this->stages->names($workspace)[$signal->data['to']] ?? null : null,
            };
        }
        foreach ($events->where('reason', 'linked') as $event) {
            $details[$event->id] = $mail[$event->detail]['subject'] ?? null;
        }
        foreach ($row->run->events->whereIn('reason', ['message_sent', 'marked_sent']) as $event) {
            $details[$event->id] = ($prepared[$event->step_id] ?? null)?->newConversationText();
        }
        foreach ($events->where('reason', 'away') as $event) {
            $details[$event->id] = (string) __('sequences::endings.away_until', ['date' => $this->day(Date::parse((string) $event->detail, $zone), $zone)]);
        }
        $found = $events->where('reason', 'sent')->filter(static fn (RunEvent $event): bool => isset($emails[$event->detail]))
            ->map(fn (RunEvent $event): string => $this->found($user, $emails[$event->detail], (string) $members->get($event->actor_id), $zone))->all();
        $pending = $row->pendingSignal();
        $asked = $pending === null ? null : $events->first(static fn (RunEvent $event): bool => $event->signalId() === $pending);

        return [
            'details' => $details,
            'found' => $found,
            'kinds' => $kinds,
            'match' => $asked instanceof RunEvent && isset($signals[$pending]) ? [
                'id' => $pending, 'kind' => $signals[$pending]->kind, 'doubt' => $asked->detail ?? 'ambiguous',
                'detail' => $details[$asked->id], 'canDecline' => $row->changeableBy($user, 'resumed'),
            ] : null,
            'messages' => array_values($links->map(static fn (string $id): array => $mail[$id] ?? ['id' => null, 'subject' => null, 'sent_at' => null, 'mailbox' => null])->all()),
        ];
    }

    // Where the email that did a step was found, for everyone who sees the run. It names no subject.
    private function found(User $user, Email $email, string $sender, string $zone): string
    {
        $account = $email->connectedAccount;
        $facts = ['time' => $email->sent_at?->setTimezone($zone)->translatedFormat('D '.__('formats.php.date_time')), 'name' => $sender,
            'mailbox' => $account instanceof ConnectedAccount ? Str::before($account->provider->getLabel(), ' /') : ''];

        return __('sequences::endings.'.match (true) {
            $email->creation_source !== EmailCreationSource::SYNC || $facts['mailbox'] === '' => 'sent_here',
            $email->user_id === $user->id => 'found_yours',
            default => 'found_theirs',
        }, $facts);
    }

    private function day(CarbonInterface $date, string $zone): string
    {
        return $date->setTimezone($zone)->translatedFormat('D '.__('formats.php.date'));
    }

    /**
     * @param  array<string, PreparedStep>  $prepared
     * @return array<string, mixed>|null the message of the current step, for as long as it has not left
     */
    private function message(User $user, Enrollment $row, array $prepared, Definition $definition): ?array
    {
        $delivery = $this->delivery->message($row);
        $text = $prepared[$row->run->step_id] ?? null;
        if ($delivery === null || ! $text instanceof PreparedStep || $delivery['state'] === SequenceMessage::SENT) {
            return null;
        }
        ['message' => $message, 'email' => $email] = $delivery;
        $window = $this->schedule->window(now(), $definition);
        $live = $row->ended_at === null && $row->decidedBy($user);

        return [
            'id' => $message->id, 'revision' => $message->revision, 'step' => $message->step_id, ...Arr::only($delivery, ['state', 'sender', 'recipient', 'error']),
            'subject' => $text->subject, 'body' => StepFiles::ofRun($row->id)->shown($text->bodyForMember()), 'attachments' => $text->attachments, 'newConversation' => $text->newConversationText(), 'edited' => $text->edit !== null,
            'sendsAt' => $email?->scheduled_for?->greaterThan($window) ? $email->scheduled_for : $window,
            'canApprove' => $live && $message->state === SequenceMessage::REVIEW && $row->awaits($message->step_id, SequenceMessage::APPROVAL),
            'canSettle' => $live && $delivery['state'] === SequenceMessage::UNCERTAIN && $row->automationHold() === AutomationHold::UNCERTAIN,
        ];
    }

    /** @return array{id: string, subject: string, sent_at: ?CarbonInterface, mailbox: ?string}|null */
    private function mail(User $user, Email $email): ?array
    {
        if ($user->cannot('view', $email)) {
            return null;
        }

        return [
            'id' => $email->id,
            'subject' => $user->can('viewSubject', $email) ? $email->subject : __('sequences::progress.subject_hidden'),
            'sent_at' => $email->sent_at,
            'mailbox' => $email->connectedAccount?->email_address,
        ];
    }

    private function meeting(User $user, string $id): ?string
    {
        $meeting = Meeting::query()->where('workspace_id', $user->currentWorkspace->id)->find($id);

        return $meeting && $user->can('view', $meeting) ? $meeting->title : null;
    }
}

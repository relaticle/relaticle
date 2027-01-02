<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Models;

use App\Casts\AsCanonicalEmail;
use App\Enums\CrmEntity;
use App\Enums\CustomAttributes\TaskField;
use App\Models\People;
use App\Models\Scopes\WorkspaceScope;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Str;
use Relaticle\CustomAttributes\Facades\CustomAttributesType;
use Relaticle\Sequences\Data\AutomationHold;
use Relaticle\Sequences\Data\Definition;
use Relaticle\Sequences\Data\EnrollmentInput;
use Relaticle\Sequences\Data\PreparedStep;
use Relaticle\Sequences\Data\Step;
use Relaticle\Sequences\Execution\Models\Run;
use Relaticle\Sequences\Execution\Models\RunEvent;
use Relaticle\Sequences\Models\Concerns\ScopedToWorkspace;

/**
 * @property array<string, string>|null $assignments
 * @property array<string, array<string, mixed>> $overrides
 * @property array<string, string|null> $protected_values
 * @property array<string, array{value: mixed, text: ?string}>|null $baselines
 * @property array<string, array<string, mixed>>|null $prepared
 * @property array<string, array{value: mixed, text: ?string}>|null $field_values
 * @property int|null $personal_access_token_id
 * @property CarbonImmutable|null $starts_on
 * @property array<string, string>|null $ai_texts
 */
#[Table('sequence_enrollments')]
#[Fillable([
    'workspace_id', 'sequence_id', 'run_id', 'source_type', 'source_id', 'target_type', 'target_id', 'recipient_id',
    'owner_id', 'address', 'overrides', 'protected_values', 'ended_at', 'assignments', 'baselines', 'prepared',
    'credential_user_id', 'oauth_client_id', 'personal_access_token_id', 'field_values',
    'connected_account_id', 'starts_on', 'batch_id', 'ai_texts',
])]
final class Enrollment extends Model
{
    use ScopedToWorkspace;

    /** @var list<string> */
    public const array HOLDS = ['review', 'values'];

    public const string DECISION = 'decision';

    public const string STOPPED = 'stopped';

    /** The days a run still listens after its last planned moment: the last task closes then, and a late reply counts until then. */
    public const int LISTEN_DAYS = 14;

    /** @var array<string, string> */
    public const array EXITS = [SequenceSignal::REPLY => 'replied', SequenceSignal::MEETING => 'meeting_booked', SequenceSignal::STAGE => 'stage_reached'];

    /** @var list<string> the changes that answer what a run asks its owner */
    private const array ANSWERS = ['replied', 'meeting_booked', 'stage_reached', 'bounced', 'reviewed', 'change_confirmed'];

    public const string PROGRESS_SQL = "case when sequence_runs.state = 'paused' and sequence_runs.expected_event like 'match:%' then 'match_needed'"
        ." when sequence_runs.state = 'waiting' and sequence_runs.expected_event = '".Run::WAIT.SequenceMessage::APPROVAL."' then 'approval_needed'"
        ." when sequence_runs.state = 'waiting' and sequence_runs.expected_event = '".Run::WAIT.SequenceMessage::OUTBOX."' then 'queued'"
        ." when sequence_runs.state = 'failed' and exists (select 1 from sequence_run_events"
        ." where sequence_run_events.run_id = sequence_runs.id and sequence_run_events.reason = 'blocked'"
        ." and sequence_runs.expected_event = 'retry:' || sequence_run_events.id"
        ." and split_part(sequence_run_events.event_key, ':', 2) in ('review', 'values')) then 'review_needed'"
        ." when sequence_runs.state = 'failed' and exists (select 1 from sequence_run_events"
        ." where sequence_run_events.run_id = sequence_runs.id and sequence_run_events.reason = 'blocked'"
        ." and sequence_runs.expected_event = 'retry:' || sequence_run_events.id"
        ." and split_part(sequence_run_events.event_key, ':', 2) = '".AutomationHold::PREFIX."') then 'automation_held' else sequence_runs.state end";

    private const string DECISION_SQL = '('.self::PROGRESS_SQL.") in ('pending', 'approval_needed', 'review_needed', 'match_needed', 'automation_held', 'failed')";

    // Runs that wait for a decision, then open tasks, then paused runs and runs that move on their own, then ended ones.
    private const string URGENCY_SQL = 'case when sequence_enrollments.ended_at is not null then 3 when '.self::DECISION_SQL.' then 0'
        ." when sequence_runs.state = 'open' then 1 else 2 end";

    /** @var array<string, array{string, string}> the icon and the color of each progress state */
    private const array LOOKS = [
        'proposed' => ['lucide-log-in', 'warning'],
        'pending' => ['lucide-circle-alert', 'warning'],
        'approval_needed' => ['lucide-eye', 'warning'],
        'review_needed' => ['lucide-circle-alert', 'warning'],
        'match_needed' => ['lucide-circle-question-mark', 'warning'],
        'automation_held' => ['lucide-shield-alert', 'warning'],
        'failed' => ['lucide-circle-x', 'danger'],
        'open' => ['lucide-square-check', 'primary'],
        'waiting' => ['lucide-clock-3', 'gray'],
        'queued' => ['lucide-send', 'gray'],
        'paused' => ['lucide-circle-pause', 'gray'],
        'stopped' => ['lucide-circle-stop', 'gray'],
        'dismissed' => ['lucide-circle-minus', 'gray'],
        'finished' => ['lucide-circle-check', 'success'],
        'contacted' => ['lucide-handshake', 'success'],
        'replied' => ['lucide-reply', 'success'],
        'meeting_booked' => ['lucide-calendar-check', 'success'],
        'stage_reached' => ['lucide-flag', 'success'],
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['address' => AsCanonicalEmail::class, 'overrides' => 'array', 'protected_values' => 'array', 'ended_at' => 'immutable_datetime', 'assignments' => 'array',
            'baselines' => 'array', 'prepared' => 'array', 'field_values' => 'array', 'personal_access_token_id' => 'integer',
            'starts_on' => 'immutable_date', 'ai_texts' => 'array'];
    }

    /** @return HasMany<SequenceTask, $this> */
    public function reminders(): HasMany
    {
        return $this->hasMany(SequenceTask::class, 'run_id', 'run_id');
    }

    public function followsTarget(Task $task): bool
    {
        $relation = CrmEntity::from($this->target_type)->relationName();

        return $task->{$relation}()->whereKey($this->target_id)->exists();
    }

    public static function stateLabel(string $state): string
    {
        return (string) __("sequences::progress.$state");
    }

    /** @return array{icon: string, color: string} */
    public static function stateLook(string $state): array
    {
        [$icon, $color] = self::LOOKS[$state];

        return ['icon' => $icon, 'color' => $color];
    }

    public function progressState(): string
    {
        if ($this->pendingSignal() !== null) {
            return 'match_needed';
        }
        if ($this->heldStep() instanceof PreparedStep) {
            return 'review_needed';
        }
        if ($this->automationHold() !== null) {
            return 'automation_held';
        }
        $wait = $this->waitReason();
        if ($wait === SequenceMessage::APPROVAL || $wait === SequenceMessage::OUTBOX) {
            return $wait === SequenceMessage::APPROVAL ? 'approval_needed' : 'queued';
        }

        return $this->run->state;
    }

    public function isOverdue(string $timezone): bool
    {
        return $this->ended_at === null && $this->progressState() === 'open'
            && $this->run->steps->firstWhere('step_id', $this->run->step_id)?->planned_at->lessThan(today($timezone)) === true;
    }

    public function pendingSignal(): ?string
    {
        $expected = (string) $this->run->expected_event;

        return $this->run->state === 'paused' && str_starts_with($expected, Run::MATCH) ? Str::after($expected, Run::MATCH) : null;
    }

    // The person is out of office, and the run goes on by itself at this time.
    public function awayUntil(): ?CarbonImmutable
    {
        return $this->run->state === 'paused' && str_starts_with((string) $this->run->expected_event, Run::AWAY) ? $this->run->wake_at : null;
    }

    public function waitReason(): ?string
    {
        $expected = (string) $this->run->expected_event;

        return $this->run->state === 'waiting' && str_starts_with($expected, Run::WAIT) ? Str::after($expected, Run::WAIT) : null;
    }

    // Live on this step and waiting for the outbox or for its sender: the only moments a message may move.
    public function awaits(string $stepId, string ...$reasons): bool
    {
        return $this->ended_at === null && $this->run->step_id === $stepId && in_array($this->waitReason(), $reasons, true);
    }

    // A step that no person does is skipped while nothing of it has left: held for a reason that allows it, or waiting for approval.
    public function canSkip(Step $step): bool
    {
        return $step->policy !== 'required' && ($this->awaits($step->id, SequenceMessage::APPROVAL)
            || ($this->run->step_id === $step->id && in_array($this->automationHold(), AutomationHold::SKIPPABLE, true)));
    }

    public function end(string $state): void
    {
        $this->run->transition($state);
        $this->update(['ended_at' => now()]);
    }

    /** @return HasMany<RunMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(RunMessage::class, 'run_id', 'run_id');
    }

    public function blockReason(): ?string
    {
        return $this->blockEvent()?->blockReason();
    }

    public function automationHold(): ?string
    {
        return AutomationHold::reason($this->blockEvent());
    }

    public function automationHoldText(): ?string
    {
        $reason = $this->automationHold();
        if ($reason === null) {
            return null;
        }
        $published = $this->getAttribute('published_version_id') ?? Sequence::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $this->workspace_id)
            ->whereKey($this->sequence_id)->value('published_version_id');

        return AutomationHold::text($reason, $published !== $this->run->version_id);
    }

    // What a person puts right before the owner retries a step that could not start.
    public function failureText(): ?string
    {
        if ($this->progressState() !== 'failed') {
            return null;
        }
        $reason = $this->blockReason();
        $field = TaskField::tryFrom((string) $reason);

        return match (true) {
            $reason === null => (string) __('sequences::progress.exhausted'),
            $reason === 'workspace' => (string) __('sequences::progress.restore_workspace'),
            $field instanceof TaskField => (string) __('sequences::progress.restore_field', [
                'field' => $field->getDisplayName(), 'type' => CustomAttributesType::getFieldType($field->getFieldType())->label,
            ]),
            default => (string) __('sequences::progress.check_access'),
        };
    }

    public function releaseFromConnection(?string $actorId, string $source): void
    {
        if ($this->credential_user_id === null && $this->oauth_client_id === null && $this->personal_access_token_id === null) {
            return;
        }
        $this->update(['credential_user_id' => null, 'oauth_client_id' => null, 'personal_access_token_id' => null]);
        $this->run->events()->create([
            'workspace_id' => $this->workspace_id, 'step_id' => $this->run->step_id, 'event_key' => 'released:'.Str::ulid(),
            'actor_id' => $actorId, 'source' => $source, 'reason' => 'released', 'occurred_at' => now(),
        ]);
    }

    // The event a failed run waits on, whatever was recorded on the run after it.
    public function blockEvent(): ?RunEvent
    {
        $run = $this->run;
        if ($run->state !== 'failed') {
            return null;
        }
        $id = Str::after((string) $run->expected_event, 'retry:');

        return match (true) {
            $run->relationLoaded('retryEvent') => $run->retryEvent,
            $run->relationLoaded('events') => $run->events->firstWhere('id', $id),
            default => $run->events()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $this->workspace_id)->find($id),
        };
    }

    public function heldStep(): ?PreparedStep
    {
        if (! in_array($this->blockReason(), self::HOLDS, true)) {
            return null;
        }

        return PreparedStep::fromArray($this->run->step_id, $this->prepared[$this->run->step_id] ?? []);
    }

    public function assignee(Step $step): ?string
    {
        return $this->assignments[$step->id] ?? $step->assigneeId ?? $this->owner_id;
    }

    public function expiryAt(Step $step, ?Step $next): ?CarbonImmutable
    {
        if (! $step->canExpire() || $next?->mode === 'automatic') {
            return null;
        }
        $planned = $this->run->steps()->where('step_id', ($next ?? $step)->id)->sole()->planned_at;

        return $next instanceof Step ? $planned : $planned->addDays(self::LISTEN_DAYS);
    }

    // Edit access changes every run, enroll access the runs a person owns, and an assignee the step they were given.
    // The system expires a step in the name of the owner, whatever access that owner has left.
    public function changeableBy(User $user, string $event): bool
    {
        $sequence = Sequence::query()->find($this->sequence_id);
        if (! $sequence) {
            return false;
        }
        $owns = $this->owner_id === $user->id;
        if ($user->can('changeRuns', [$sequence, $event]) || ($owns && $user->can('changeOwnRuns', [$sequence, $event]))) {
            return true;
        }
        $answers = in_array($event, self::ANSWERS, true) || ($event === 'resumed' && $this->pendingSignal() !== null)
            || ($event === 'skipped' && $this->waitReason() === SequenceMessage::APPROVAL);

        return ($answers && $this->decidedBy($user))
            || ($user->can('create', Sequence::class) && (($owns && $event === 'expired') || $this->takesChangeFrom($user, $event)));
    }

    // What waits for the owner, such as a message to approve, is decided by an owner who can read the sequence.
    public function decidedBy(User $user): bool
    {
        $sequence = $this->owner_id === $user->id ? Sequence::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $this->workspace_id)->find($this->sequence_id) : null;

        return $sequence instanceof Sequence && $user->can('create', Sequence::class) && $user->can('view', $sequence);
    }

    private function takesChangeFrom(User $assignee, string $event): bool
    {
        $step = $this->remaining($this->definition())[0];

        return in_array($event, [...$step->outcomes(), 'rescheduled'], true) && $this->assignee($step) === $assignee->id;
    }

    public function pauseBySystem(string $reason): void
    {
        $this->run->transition('paused');
        $this->run->events()->create([
            'workspace_id' => $this->workspace_id, 'step_id' => $this->run->step_id, 'event_key' => $reason.':'.Str::ulid(),
            'source' => 'system', 'reason' => $reason, 'occurred_at' => now(),
        ]);
    }

    public function definition(): Definition
    {
        $loaded = $this->run->relationLoaded('version') ? $this->run->version : null;
        $version = $loaded?->sequence_id === $this->sequence_id ? $loaded : SequenceVersion::query()->where('sequence_id', $this->sequence_id)->findOrFail($this->run->version_id);

        return $version->definition;
    }

    /** @return non-empty-list<Step> */
    public function remaining(Definition $definition): array
    {
        $steps = $this->input()->steps($definition);
        $index = array_search($this->run->step_id, array_column($steps, 'id'), true);
        abort_if($index === false, 409);

        return [$steps[$index], ...array_slice($steps, $index + 1)];
    }

    /** @return BelongsTo<Run, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(Run::class);
    }

    /** @return MorphTo<Model, $this> */
    public function target(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return MorphTo<Model, $this> */
    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<People, $this> */
    public function recipient(): BelongsTo
    {
        return $this->belongsTo(People::class);
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function visibleTo(Builder $query, User $user): void
    {
        abort_unless($user->can('viewAny', Sequence::class), 403);
        $query->withoutGlobalScope(WorkspaceScope::class)->where($query->qualifyColumn('workspace_id'), $user->currentWorkspace->id)
            ->where(static fn (Builder $runs): Builder => $runs->where($runs->qualifyColumn('owner_id'), $user->id)
                ->orWhereIn($runs->qualifyColumn('sequence_id'), Sequence::query()->visibleTo($user)->select('sequences.id')));
        $query->withLiveTarget();
    }

    // The runs that follow a record, or that write to it when it is a person.
    /** @param Builder<self> $query */
    #[Scope]
    protected function involving(Builder $query, string $recordId): void
    {
        $query->where(static fn (Builder $runs): Builder => $runs
            ->where($runs->qualifyColumn('target_id'), $recordId)->orWhere($runs->qualifyColumn('recipient_id'), $recordId));
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function inProgressState(Builder $query, string $state): void
    {
        $query->whereHas('run', static fn (Builder $run): Builder => $run->whereRaw(self::PROGRESS_SQL.' = ?', [$state]));
    }

    // Runs an email of that moment can still belong to: the open ones, and those that finished at most this many days before it.
    /** @param Builder<self> $query */
    #[Scope]
    protected function listeningAt(Builder $query, CarbonInterface $at, int $days = self::LISTEN_DAYS): void
    {
        $query->where('created_at', '<=', $at)->where(static fn (Builder $live): Builder => $live->whereNull('ended_at')
            ->orWhere(static fn (Builder $ended): Builder => $ended->where('ended_at', '>=', $at->toImmutable()->subDays($days))
                ->whereIn('run_id', Run::query()->withoutGlobalScope(WorkspaceScope::class)->select('id')
                    ->whereColumn('sequence_runs.workspace_id', 'sequence_enrollments.workspace_id')->where('state', 'finished'))));
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function needingDecision(Builder $query): void
    {
        $query->whereNull('ended_at')->whereHas('run', static fn (Builder $run): Builder => $run->whereRaw(self::DECISION_SQL));
    }

    // The runs of one sequence that changeableBy() lets a member change with a command for many.
    /** @param Builder<self> $query */
    #[Scope]
    protected function changeable(Builder $query, User $user, Sequence $sequence, string $command): void
    {
        match (true) {
            $user->can('changeRuns', [$sequence, $command]) => $query->where('sequence_enrollments.sequence_id', $sequence->id),
            $user->can('changeOwnRuns', [$sequence, $command]) => $query->where('sequence_enrollments.sequence_id', $sequence->id)->where('sequence_enrollments.owner_id', $user->id),
            default => $query->whereKey([]),
        };
    }

    // The runs a command for many can change. A paused run with an open question is resumed only by its answer.
    /** @param Builder<self> $query */
    #[Scope]
    protected function taking(Builder $query, string $command): void
    {
        $query->whereNull('sequence_enrollments.ended_at')->whereHas('run', static fn (Builder $run): Builder => match ($command) {
            'paused' => $run->whereIn('state', ['waiting', 'open']),
            'resumed' => $run->where('state', 'paused')->where(static fn (Builder $run): Builder => $run->whereNull('expected_event')->orWhereNotLike('expected_event', Run::MATCH.'%')),
            default => $run,
        });
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function urgentFirst(Builder $query): void
    {
        $query->orderBy(Run::query()->withoutGlobalScope(WorkspaceScope::class)
            ->whereColumn('sequence_runs.id', 'sequence_enrollments.run_id')->selectRaw(self::URGENCY_SQL))->orderByDesc('sequence_enrollments.id');
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function withLiveTarget(Builder $query): void
    {
        $bound = static fn (Builder $record): Builder => $record->withoutGlobalScope(WorkspaceScope::class)
            ->whereColumn($record->qualifyColumn('workspace_id'), 'sequence_enrollments.workspace_id');
        $query->whereHasMorph('target', array_column(CrmEntity::linkable(), 'value'), $bound)
            ->where(static fn (Builder $query): Builder => $query->whereNull('recipient_id')->orWhereHas('recipient', $bound));
    }

    // A stored run without an address has none on purpose. A null here would let a preview take the only one.
    public function input(): EnrollmentInput
    {
        return new EnrollmentInput(CrmEntity::from($this->target_type), $this->target_id, "$this->target_type:$this->target_id",
            $this->recipient_id, $this->address ?? '', $this->owner_id, $this->overrides,
            mailboxId: $this->connected_account_id, startsOn: $this->starts_on?->toDateString());
    }
}

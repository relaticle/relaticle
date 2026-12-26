<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Execution\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Date;
use Relaticle\Sequences\Models\Concerns\ScopedToWorkspace;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\SequenceMessage;
use Relaticle\Sequences\Models\SequenceVersion;

/**
 * @property CarbonImmutable|null $wake_at
 * @property array{state: string, wake_at: ?string, expected_event: ?string, attempts: int}|null $suspended
 */
#[Table('sequence_runs')]
#[Fillable(['workspace_id', 'version_id', 'state', 'step_id', 'wake_at', 'expected_event', 'attempts', 'suspended'])]
final class Run extends Model
{
    use ScopedToWorkspace;

    /** @param Builder<self> $query */
    #[Scope]
    protected function due(Builder $query): void
    {
        // Of the paused runs only a question and an absence end by themselves.
        $query->whereIn('state', ['waiting', 'open', 'paused'])->where('wake_at', '<=', now())
            ->where(static fn (Builder $timed): Builder => $timed->whereNot('state', 'paused')
                ->orWhereLike('expected_event', self::MATCH.'%')->orWhereLike('expected_event', self::AWAY.'%'));
    }

    public function transition(string $state, ?CarbonImmutable $wakeAt = null, ?string $expectedEvent = null, ?string $stepId = null): void
    {
        $this->update([
            'state' => $state, 'step_id' => $stepId ?? $this->step_id,
            'wake_at' => $wakeAt, 'expected_event' => $expectedEvent, 'attempts' => 0, 'suspended' => null,
        ]);
    }

    public const string WAIT = 'wait:';

    // A wait that clears by itself: no event, no attempt. Without a time it ends when its reason does.
    public function defer(string $reason, ?CarbonImmutable $until = null): void
    {
        $this->update(['wake_at' => $until, 'expected_event' => self::WAIT.$reason]);
    }

    public const string MATCH = 'match:';

    public const string AWAY = 'away:';

    // Asks the owner whether a signal belongs to this run. Nobody has to answer, so the question has an end.
    public function ask(string $signalId): void
    {
        $this->suspend(self::MATCH.$signalId, now()->addDays(Enrollment::LISTEN_DAYS));
    }

    // A run that a person paused, or that never started, has no time to wake: only a person moves it on.
    public function suspend(string $expectedEvent, ?CarbonImmutable $wakeAt): void
    {
        $prior = $this->suspended ?? [
            'state' => $this->state, 'wake_at' => $this->wake_at?->toIso8601String(),
            'expected_event' => $this->expected_event, 'attempts' => $this->attempts,
        ];
        $this->update([
            'suspended' => $prior, 'state' => 'paused', 'expected_event' => $expectedEvent, 'attempts' => 0,
            'wake_at' => in_array($prior['state'], ['paused', 'pending'], true) ? null : $wakeAt,
        ]);
    }

    public function restore(): void
    {
        $prior = $this->suspended ?? ['state' => 'paused', 'wake_at' => null, 'expected_event' => null, 'attempts' => 0];
        // What a wait was waiting for may have changed while the run was held, so its step is looked at again at once.
        $again = $prior['state'] === 'waiting' && str_starts_with((string) $prior['expected_event'], self::WAIT);
        $this->update([
            'state' => $prior['state'], 'wake_at' => $again ? now() : ($prior['wake_at'] === null ? null : Date::parse($prior['wake_at'])->utc()),
            'expected_event' => $prior['expected_event'], 'attempts' => $prior['attempts'], 'suspended' => null,
        ]);
    }

    /** @param array<string, CarbonImmutable> $dates */
    public function reschedule(array $dates): void
    {
        foreach ($this->steps()->whereIn('step_id', array_keys($dates))->get() as $step) {
            $step->update(['planned_at' => $dates[$step->step_id]]);
        }
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['wake_at' => 'immutable_datetime', 'suspended' => 'array'];
    }

    /** @return HasMany<StepRun, $this> */
    public function steps(): HasMany
    {
        return $this->hasMany(StepRun::class);
    }

    /** @return HasMany<RunEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(RunEvent::class);
    }

    /** @return HasOne<RunEvent, $this> */
    public function retryEvent(): HasOne
    {
        return $this->hasOne(RunEvent::class)->whereExists(static fn (QueryBuilder $run): QueryBuilder => $run->from('sequence_runs')
            ->whereColumn('sequence_runs.id', 'sequence_run_events.run_id')
            ->whereRaw("sequence_runs.expected_event = 'retry:' || sequence_run_events.id"));
    }

    /** @return BelongsTo<SequenceVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(SequenceVersion::class);
    }

    /** @return HasMany<SequenceMessage, $this> */
    public function sequenceMessages(): HasMany
    {
        return $this->hasMany(SequenceMessage::class);
    }
}

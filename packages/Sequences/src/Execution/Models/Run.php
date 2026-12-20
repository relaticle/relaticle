<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Execution\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Date;
use Relaticle\Sequences\Models\Concerns\ScopedToWorkspace;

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
        $query->whereIn('state', ['waiting', 'open'])->where('wake_at', '<=', now());
    }

    public function transition(string $state, ?CarbonImmutable $wakeAt = null, ?string $expectedEvent = null, ?string $stepId = null): void
    {
        $this->update([
            'state' => $state, 'step_id' => $stepId ?? $this->step_id,
            'wake_at' => $wakeAt, 'expected_event' => $expectedEvent, 'attempts' => 0, 'suspended' => null,
        ]);
    }

    public const string WAIT = 'wait:';

    // A wait that clears by itself: no event, no attempt, only a later look.
    public function defer(string $reason, CarbonImmutable $until): void
    {
        $this->update(['wake_at' => $until, 'expected_event' => self::WAIT.$reason]);
    }

    public function suspend(string $expectedEvent): void
    {
        $this->update([
            'suspended' => $this->suspended ?? [
                'state' => $this->state, 'wake_at' => $this->wake_at?->toIso8601String(),
                'expected_event' => $this->expected_event, 'attempts' => $this->attempts,
            ],
            'state' => 'paused', 'wake_at' => null, 'expected_event' => $expectedEvent, 'attempts' => 0,
        ]);
    }

    public function restore(): void
    {
        $prior = $this->suspended ?? ['state' => 'paused', 'wake_at' => null, 'expected_event' => null, 'attempts' => 0];
        $this->update([
            'state' => $prior['state'], 'wake_at' => $prior['wake_at'] === null ? null : Date::parse($prior['wake_at'])->utc(),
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
}

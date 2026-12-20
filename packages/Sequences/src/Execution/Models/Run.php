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
use Relaticle\Sequences\Models\Concerns\ScopedToWorkspace;

/** @property CarbonImmutable|null $wake_at */
#[Table('sequence_runs')]
#[Fillable(['workspace_id', 'version_id', 'state', 'step_id', 'wake_at', 'expected_event', 'attempts'])]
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
            'wake_at' => $wakeAt, 'expected_event' => $expectedEvent, 'attempts' => 0,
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
        return ['wake_at' => 'immutable_datetime'];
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

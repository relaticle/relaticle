<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Execution\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Relaticle\Sequences\Models\Concerns\ScopedToWorkspace;

/** @property CarbonImmutable $planned_at */
#[Table('sequence_step_runs')]
#[Fillable(['workspace_id', 'run_id', 'step_id', 'original_at', 'planned_at'])]
final class StepRun extends Model
{
    use ScopedToWorkspace;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['original_at' => 'immutable_datetime', 'planned_at' => 'immutable_datetime'];
    }
}

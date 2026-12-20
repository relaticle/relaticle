<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Execution\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Relaticle\Sequences\Models\Concerns\ScopedToWorkspace;

#[Table('sequence_runs')]
#[Fillable(['workspace_id', 'version_id', 'state', 'step_id', 'wake_at'])]
final class Run extends Model
{
    use ScopedToWorkspace;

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

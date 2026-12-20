<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Relaticle\Sequences\Models\Concerns\ScopedToWorkspace;

#[Fillable(['workspace_id', 'run_id', 'step_id', 'task_id', 'closed_at'])]
final class SequenceTask extends Model
{
    use ScopedToWorkspace;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['closed_at' => 'immutable_datetime'];
    }
}

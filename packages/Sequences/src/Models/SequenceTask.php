<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Models;

use App\Models\Task;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Relaticle\Sequences\Models\Concerns\ScopedToWorkspace;

#[Fillable(['workspace_id', 'run_id', 'step_id', 'task_id', 'closed_at', 'cancellation_pending'])]
final class SequenceTask extends Model
{
    use ScopedToWorkspace;

    /** @return BelongsTo<Task, $this> */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['closed_at' => 'immutable_datetime'];
    }
}

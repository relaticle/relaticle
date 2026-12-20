<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Execution\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Relaticle\Sequences\Models\Concerns\ScopedToWorkspace;

#[Table('sequence_run_events', timestamps: false)]
#[Fillable(['workspace_id', 'run_id', 'step_id', 'event_key', 'actor_id', 'source', 'reason', 'detail', 'intent', 'occurred_at'])]
final class RunEvent extends Model
{
    use ScopedToWorkspace;

    public function blockReason(): ?string
    {
        return $this->reason === 'blocked' ? Str::between($this->event_key, 'blocked:', ':') : null;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['occurred_at' => 'immutable_datetime'];
    }
}

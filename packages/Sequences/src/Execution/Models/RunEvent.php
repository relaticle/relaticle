<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Execution\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Relaticle\Sequences\Models\Concerns\ScopedToWorkspace;

/** @property CarbonImmutable $occurred_at */
#[Table('sequence_run_events', timestamps: false)]
#[Fillable(['workspace_id', 'run_id', 'step_id', 'event_key', 'actor_id', 'source', 'reason', 'detail', 'intent', 'occurred_at'])]
final class RunEvent extends Model
{
    use ScopedToWorkspace;

    // One request of one member leaves one event on each run it changed.
    public static function commandKey(string $actorId, string $requestId): string
    {
        return "command:$actorId:".hash('sha256', $requestId);
    }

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

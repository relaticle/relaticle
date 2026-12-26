<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Execution\Actions;

use Carbon\CarbonImmutable;
use Relaticle\Sequences\Execution\Models\Run;

final readonly class ResolveReview
{
    /** @param  array<string, CarbonImmutable>  $dates */
    public function execute(Run $run, bool $approved, string $actorId, string $source, array $dates = []): void
    {
        $run->reschedule($dates);
        $run->update([
            'state' => $approved ? 'waiting' : 'dismissed',
            'wake_at' => $approved ? $run->steps()->where('step_id', $run->step_id)->sole()->planned_at : null,
            'expected_event' => null,
        ]);
        $run->events()->create([
            'workspace_id' => $run->workspace_id, 'event_key' => 'review', 'actor_id' => $actorId,
            'source' => $source, 'reason' => $approved ? 'approved' : 'dismissed', 'occurred_at' => now(),
        ]);
    }
}

<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Execution\Actions;

use Carbon\CarbonImmutable;
use Relaticle\Sequences\Execution\Models\Run;

final readonly class AdvanceRun
{
    /** @param 'retried'|'opened'|'failed'|'blocked' $outcome */
    public function execute(Run $run, string $stepId, string $eventKey, string $outcome, CarbonImmutable $occurredAt, ?CarbonImmutable $wakeAt): void
    {
        if ($run->step_id !== $stepId || $run->events()->where('event_key', $eventKey)->exists()) {
            return;
        }

        $matches = match ($outcome) {
            'retried' => $run->state === 'failed' && $eventKey === $run->expected_event,
            'opened', 'failed', 'blocked' => $run->state === 'waiting' && $run->wake_at?->lessThanOrEqualTo($occurredAt),
        };
        if (! $matches) {
            return;
        }

        if ($outcome === 'failed' && $run->attempts < 2) {
            $outcome = 'retrying';
            $wakeAt = $occurredAt->addMinutes($run->attempts === 0 ? 1 : 5);
        }

        $event = $run->events()->create([
            'workspace_id' => $run->workspace_id, 'event_key' => $eventKey,
            'source' => 'system', 'reason' => $outcome, 'occurred_at' => $occurredAt,
        ]);
        [$state, $expected] = match ($outcome) {
            'opened' => ['open', "resolve:$stepId"],
            'failed', 'blocked' => ['failed', "retry:$event->id"],
            'retrying', 'retried' => ['waiting', null],
        };
        $run->update([
            'state' => $state, 'expected_event' => $expected, 'wake_at' => $wakeAt,
            'attempts' => $outcome === 'retried' ? 0 : $run->attempts + 1,
        ]);
    }
}

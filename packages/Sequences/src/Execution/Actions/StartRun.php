<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Execution\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Relaticle\Sequences\Execution\Models\Run;

final readonly class StartRun
{
    /** @param non-empty-array<string, CarbonImmutable> $dates */
    public function execute(string $workspaceId, string $versionId, array $dates, bool $pending, string $actorId, string $source, string $reason): Run
    {
        return DB::transaction(static function () use ($workspaceId, $versionId, $dates, $pending, $actorId, $source, $reason): Run {
            $first = array_key_first($dates);
            $run = Run::query()->create([
                'workspace_id' => $workspaceId,
                'version_id' => $versionId,
                'state' => $pending ? 'pending' : 'waiting',
                'step_id' => $first,
                'wake_at' => $pending ? null : $dates[$first],
                'expected_event' => $pending ? 'review' : null,
            ]);
            foreach ($dates as $id => $date) {
                $run->steps()->create([
                    'workspace_id' => $workspaceId, 'step_id' => $id, 'original_at' => $date, 'planned_at' => $date,
                ]);
            }
            $run->events()->create([
                'workspace_id' => $workspaceId, 'event_key' => 'start', 'actor_id' => $actorId,
                'source' => $source, 'reason' => $reason, 'occurred_at' => now(),
            ]);

            return $run;
        });
    }
}

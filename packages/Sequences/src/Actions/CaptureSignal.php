<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\Scopes\WorkspaceScope;
use Carbon\CarbonInterface;
use Relaticle\Sequences\Jobs\ProcessSignalJob;
use Relaticle\Sequences\Models\SequenceSignal;

final readonly class CaptureSignal
{
    /**
     * @param  array<string, mixed>  $data
     * @return ?string the id of the signal this call stored
     */
    public function execute(string $workspaceId, string $kind, string $eventId, string $source, CarbonInterface $occurredAt, array $data, ?string $actorId = null, bool $push = true): ?string
    {
        $id = new SequenceSignal()->newUniqueId();
        $inserted = SequenceSignal::query()->withoutGlobalScope(WorkspaceScope::class)->insertOrIgnore([
            'id' => $id, 'workspace_id' => $workspaceId, 'kind' => $kind, 'event_id' => $eventId, 'source' => $source, 'actor_id' => $actorId,
            'data' => json_encode($data, JSON_THROW_ON_ERROR), 'occurred_at' => $occurredAt->utc()->toDateTimeString(),
            'created_at' => now()->toDateTimeString(),
        ]);

        if ($inserted === 1 && $push) {
            ProcessSignalJob::push($workspaceId, $id, $source);
        }

        return $inserted === 1 ? $id : null;
    }
}

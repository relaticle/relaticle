<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\Scopes\WorkspaceScope;
use Illuminate\Support\Collection;
use Relaticle\Sequences\Execution\Models\Run;
use Relaticle\Sequences\Models\Enrollment;

final readonly class LockAddressRuns
{
    // One order wherever more than one run is locked: the address key, the enrollment rows by id, then each run.
    // A path that goes on to lock one run of its own calls this first, with no run locked yet.
    /**
     * @param  list<string>  $addresses
     * @return Collection<int, Run> the live runs at the addresses
     */
    public function execute(string $workspaceId, array $addresses, bool $runs = true): Collection
    {
        $rows = Enrollment::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspaceId)
            ->whereIn('address', $addresses)->whereNull('ended_at')->orderBy('id')->lockForUpdate()->pluck('run_id');
        if (! $runs) {
            return new Collection;
        }

        return $rows->map(static fn (string $runId): ?Run => Run::query()->withoutGlobalScope(WorkspaceScope::class)
            ->where('workspace_id', $workspaceId)->whereKey($runId)->lockForUpdate()->first())->filter()->values();
    }
}

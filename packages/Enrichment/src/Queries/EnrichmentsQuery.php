<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Queries;

use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Relaticle\Enrichment\EnrichmentAccess;
use Relaticle\Enrichment\Enums\EnrichmentKind;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Models\Enrichment;

final readonly class EnrichmentsQuery
{
    public const int MAX_PER_PAGE = 100;

    /** @return LengthAwarePaginator<int, Enrichment> */
    public function paginate(
        User $user,
        string $workspaceId,
        ?EnrichmentStatus $status = null,
        ?EnrichmentKind $kind = null,
        int $perPage = 25,
        int $page = 1,
    ): LengthAwarePaginator {
        return $this->for($user, $workspaceId)
            ->when($status, fn (Builder $query): Builder => $query->where('status', $status))
            ->when($kind, fn (Builder $query): Builder => $query->where('kind', $kind))
            ->with('record')
            ->orderByDesc('id')
            ->paginate(min($perPage, self::MAX_PER_PAGE), ['*'], 'page', $page);
    }

    public function find(User $user, string $workspaceId, string $id): ?Enrichment
    {
        return $this->for($user, $workspaceId)->with('record')->find($id);
    }

    /** @return Builder<Enrichment> */
    private function for(User $user, string $workspaceId): Builder
    {
        abort_unless(EnrichmentAccess::offered($user, $workspaceId), 403);

        return Enrichment::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspaceId);
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Workspaces\Queries;

use App\Domain\Workspaces\Data\AuditFilters;
use App\Models\ActivityLog\Activity;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Who changed or deleted which record, and when. The rows outlive the record.
 */
final readonly class AuditTrailQuery
{
    /**
     * @return LengthAwarePaginator<int, Activity>
     */
    public function paginate(Workspace $workspace, AuditFilters $filters, int $page, int $perPage): LengthAwarePaginator
    {
        $direction = $filters->isOldestFirst ? 'asc' : 'desc';

        return $this->for($workspace)
            ->with('causer')
            ->when($filters->search !== '', static fn (Builder $query): Builder => $query->aboutRecordNamed($workspace, $filters->search))
            ->when($filters->event, static fn (Builder $query, string $event): Builder => $query->ofEvent($event))
            ->when($filters->type, static fn (Builder $query, string $type): Builder => $query->where('activity_log.subject_type', $type))
            ->when($filters->causer, static fn (Builder $query, string $causer): Builder => $query->where('causer_type', 'user')->where('causer_id', $causer))
            ->when($filters->source, static fn (Builder $query) => $query->fromSource($filters->source))
            ->when($filters->from, static fn (Builder $query): Builder => $query->where('activity_log.created_at', '>=', $filters->from))
            ->when($filters->before, static fn (Builder $query): Builder => $query->where('activity_log.created_at', '<', $filters->before))
            ->orderBy('activity_log.created_at', $direction)
            ->orderBy('activity_log.id', $direction)
            ->paginate($perPage, page: $page);
    }

    public function find(Workspace $workspace, int $id): Activity
    {
        return $this->for($workspace)->findOrFail($id);
    }

    /**
     * @return Builder<Activity>
     */
    private function for(Workspace $workspace): Builder
    {
        return Activity::query()
            ->where('activity_log.workspace_id', $workspace->getKey())
            ->onePerSave()
            ->inAuditTrail();
    }
}

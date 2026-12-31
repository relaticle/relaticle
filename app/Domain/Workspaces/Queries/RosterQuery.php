<?php

declare(strict_types=1);

namespace App\Domain\Workspaces\Queries;

use App\Domain\Workspaces\Data\RosterEntry;
use App\Models\User;
use App\Models\Workspace;
use App\Support\LikePattern;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Everyone with access to a workspace, joined or not.
 */
final readonly class RosterQuery
{
    /**
     * @return LengthAwarePaginator<int, RosterEntry>
     */
    public function paginate(Workspace $workspace, string $search, int $page, int $perPage): LengthAwarePaginator
    {
        $rows = DB::query()
            ->fromSub($this->invitations($workspace)->unionAll($this->members($workspace)), 'roster')
            ->when($search !== '', static fn (Builder $query): Builder => $query->where('search_blob', 'like', '%'.LikePattern::escape(mb_strtolower($search)).'%'))
            ->orderBy('sort_group')
            ->orderBy('sort_key')
            ->paginate(perPage: $perPage, page: $page);

        return $rows->setCollection($this->entries($workspace, $rows->getCollection()));
    }

    /**
     * Ownership lives on workspaces.user_id, not the pivot, so the owner joins by a
     * second where leg with a null role. Selecting through users also drops
     * orphaned pivot rows, which production can hold and which 500 on render.
     */
    private function members(Workspace $workspace): Builder
    {
        return DB::table('users')
            ->selectRaw(
                <<<'SQL'
                    users.id as id,
                    users.id as member_id,
                    users.email as email,
                    coalesce((select role from workspace_user where workspace_user.user_id = users.id and workspace_user.workspace_id = ? limit 1), '') as role,
                    null::timestamp as expires_at,
                    1 as sort_group,
                    lower(users.name) as sort_key,
                    lower(users.name || ' ' || users.email) as search_blob
                    SQL,
                [$workspace->id],
            )
            ->where(static fn (Builder $query): Builder => $query
                ->where('users.id', $workspace->user_id)
                ->orWhereExists(static fn (Builder $exists): Builder => $exists
                    ->from('workspace_user')
                    ->whereColumn('workspace_user.user_id', 'users.id')
                    ->where('workspace_user.workspace_id', $workspace->id)));
    }

    // Sorted ahead of the members: an invitation is the row somebody still has
    // to act on, and there are never many of them.
    private function invitations(Workspace $workspace): Builder
    {
        return DB::table('workspace_invitations')
            ->selectRaw(
                <<<'SQL'
                    workspace_invitations.id as id,
                    null as member_id,
                    workspace_invitations.email as email,
                    workspace_invitations.role as role,
                    workspace_invitations.expires_at as expires_at,
                    0 as sort_group,
                    lower(workspace_invitations.email) as sort_key,
                    lower(workspace_invitations.email) as search_blob
                    SQL,
            )
            ->where('workspace_invitations.workspace_id', $workspace->id);
    }

    /**
     * @param  Collection<int, stdClass>  $rows
     * @return Collection<int, RosterEntry>
     */
    private function entries(Workspace $workspace, Collection $rows): Collection
    {
        $members = User::query()->whereKey($rows->pluck('member_id')->filter()->all())->get()->keyBy('id');

        return $rows->map(static fn (stdClass $row): RosterEntry => new RosterEntry(
            id: (string) $row->id,
            email: (string) $row->email,
            role: (string) $row->role,
            isOwner: $row->member_id === $workspace->user_id,
            member: $members->get((string) $row->member_id),
            expiresAt: is_string($row->expires_at) ? Date::parse($row->expires_at) : null,
        ));
    }
}

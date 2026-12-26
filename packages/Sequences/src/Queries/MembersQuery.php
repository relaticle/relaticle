<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Queries;

use App\Enums\WorkspaceCapability;
use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Collection;

final readonly class MembersQuery
{
    /** @return array{Collection<string, User>, Collection<string, User>} */
    public function of(Workspace $workspace): array
    {
        $members = $workspace->users()->get()->push($workspace->owner()->firstOrFail())->sortBy('name')->keyBy('id');
        $owners = $this->holding($workspace, $members, WorkspaceCapability::RecordsCreate)
            ->filter(static fn (User $member): bool => $member->hasVerifiedEmail());

        return [$members, $owners];
    }

    /**
     * @param  Collection<string, User>  $members
     * @return Collection<string, User>
     */
    public function holding(Workspace $workspace, Collection $members, WorkspaceCapability $capability): Collection
    {
        return $members->filter(static function (User $member) use ($workspace, $capability): bool {
            $capabilities = $workspace->user_id === $member->id
                ? WorkspaceCapability::forOwner()
                : WorkspaceRole::tryFrom((string) $member->membership->role)?->capabilities() ?? [];

            return in_array($capability, $capabilities, true);
        });
    }
}

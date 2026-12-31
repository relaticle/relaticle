<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Workspaces\Data\RosterEntry;
use App\Enums\WorkspaceCapability;
use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Auth\Access\HandlesAuthorization;

final readonly class WorkspacePolicy
{
    use HandlesAuthorization;

    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasVerifiedEmail() && $user->currentWorkspace !== null;
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Workspace $workspace): bool
    {
        return $user->belongsToWorkspace($workspace);
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->ownedWorkspaces()->count() < (int) config('relaticle.workspaces.max_owned_per_user');
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Workspace $workspace): bool
    {
        return $user->hasWorkspaceCapability($workspace->getKey(), WorkspaceCapability::WorkspaceManage);
    }

    public function manageMembers(User $user, Workspace $workspace): bool
    {
        return $user->hasWorkspaceCapability($workspace->getKey(), WorkspaceCapability::MembersManage);
    }

    public function manageAttributes(User $user, Workspace $workspace): bool
    {
        return $user->hasWorkspaceCapability($workspace->getKey(), WorkspaceCapability::FieldsManage);
    }

    public function viewActivity(User $user, Workspace $workspace): bool
    {
        return $user->hasWorkspaceCapability($workspace->getKey(), WorkspaceCapability::ActivityView);
    }

    /**
     * Granting or revoking Admin is the owner's alone, so an Admin cannot
     * escalate a peer or themselves.
     */
    public function promoteToAdmin(User $user, Workspace $workspace): bool
    {
        return $user->hasWorkspaceCapability($workspace->getKey(), WorkspaceCapability::MembersPromoteAdmin);
    }

    /**
     * Determine whether the user can add workspace members.
     */
    public function addWorkspaceMember(User $user, Workspace $workspace): bool
    {
        return $this->manageMembers($user, $workspace);
    }

    /**
     * Determine whether the user can update workspace member permissions.
     */
    public function updateWorkspaceMember(User $user, Workspace $workspace): bool
    {
        return $this->manageMembers($user, $workspace);
    }

    /**
     * Determine whether the user can remove workspace members.
     */
    public function removeWorkspaceMember(User $user, Workspace $workspace): bool
    {
        return $this->manageMembers($user, $workspace);
    }

    /**
     * What the roster offers on one row. The actions refuse the same on their own.
     */
    public function changeRoleOf(User $user, Workspace $workspace, RosterEntry $entry): bool
    {
        return $this->updateWorkspaceMember($user, $workspace) && $this->mayTouch($user, $workspace, $entry);
    }

    public function removeFromRoster(User $user, Workspace $workspace, RosterEntry $entry): bool
    {
        return $this->removeWorkspaceMember($user, $workspace) && $this->mayTouch($user, $workspace, $entry) && ! $user->is($entry->member);
    }

    private function mayTouch(User $user, Workspace $workspace, RosterEntry $entry): bool
    {
        return $entry->member instanceof User
            && ! $entry->isOwner
            && (! WorkspaceRole::keyIsAdmin($entry->role) || $this->promoteToAdmin($user, $workspace));
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Workspace $workspace): bool
    {
        return $user->hasWorkspaceCapability($workspace->getKey(), WorkspaceCapability::WorkspaceManage);
    }

    public function deleteAny(): bool
    {
        return false;
    }

    public function restore(User $user, Workspace $workspace): bool
    {
        return $user->hasWorkspaceCapability($workspace->getKey(), WorkspaceCapability::WorkspaceManage);
    }

    public function restoreAny(): bool
    {
        return false;
    }

    public function forceDelete(User $user, Workspace $workspace): bool
    {
        return $user->hasWorkspaceCapability($workspace->getKey(), WorkspaceCapability::WorkspaceManage);
    }

    public function forceDeleteAny(): bool
    {
        return false;
    }
}

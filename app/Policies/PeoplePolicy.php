<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\WorkspaceCapability;
use App\Models\People;
use App\Models\User;
use App\Policies\Concerns\ChecksWorkspaceCapability;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Auth\Access\Response;

final readonly class PeoplePolicy
{
    use ChecksWorkspaceCapability;
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $this->allowsInCurrentWorkspace($user, WorkspaceCapability::RecordsView);
    }

    public function view(User $user, People $people): bool
    {
        return $user->hasWorkspaceCapability($people->workspace_id, WorkspaceCapability::RecordsView);
    }

    public function create(User $user): bool
    {
        return $this->allowsInCurrentWorkspace($user, WorkspaceCapability::RecordsCreate);
    }

    public function update(User $user, People $people): Response
    {
        return $this->allowsRecordUpdate($user, $people->workspace_id);
    }

    public function delete(User $user, People $people): bool
    {
        return $user->hasWorkspaceCapability($people->workspace_id, WorkspaceCapability::RecordsDelete);
    }

    public function deleteAny(User $user): bool
    {
        return $this->allowsInCurrentWorkspace($user, WorkspaceCapability::RecordsDelete);
    }

    public function restore(User $user, People $people): bool
    {
        return $user->hasWorkspaceCapability($people->workspace_id, WorkspaceCapability::RecordsDelete);
    }

    public function restoreAny(User $user): bool
    {
        return $this->allowsInCurrentWorkspace($user, WorkspaceCapability::RecordsDelete);
    }

    public function forceDelete(User $user, People $people): bool
    {
        return $user->hasWorkspaceCapability($people->workspace_id, WorkspaceCapability::RecordsForceDelete);
    }

    public function forceDeleteAny(User $user): bool
    {
        return $user->hasWorkspaceCapability($user->currentWorkspace?->getKey(), WorkspaceCapability::RecordsForceDelete);
    }

    public function exportAny(User $user): bool
    {
        return $user->hasWorkspaceCapability($user->currentWorkspace?->getKey(), WorkspaceCapability::DataExport);
    }
}

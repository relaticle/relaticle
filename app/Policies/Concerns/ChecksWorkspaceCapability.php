<?php

declare(strict_types=1);

namespace App\Policies\Concerns;

use App\Enums\WorkspaceCapability;
use App\Models\User;
use Illuminate\Auth\Access\Response;

trait ChecksWorkspaceCapability
{
    private function allowsInCurrentWorkspace(User $user, WorkspaceCapability $capability): bool
    {
        return $user->hasVerifiedEmail()
            && $user->hasWorkspaceCapability($user->currentWorkspace?->getKey(), $capability);
    }

    private function allowsRecordUpdate(User $user, ?string $workspaceId): Response
    {
        return $user->hasWorkspaceCapability($workspaceId, WorkspaceCapability::RecordsUpdate)
            ? Response::allow()
            : Response::deny(__('workspaces.capabilities.records.update.denied'));
    }
}

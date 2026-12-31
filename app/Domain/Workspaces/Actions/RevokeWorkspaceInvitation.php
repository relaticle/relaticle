<?php

declare(strict_types=1);

namespace App\Domain\Workspaces\Actions;

use App\Models\User;
use App\Models\WorkspaceInvitation;
use Illuminate\Support\Facades\Gate;

final readonly class RevokeWorkspaceInvitation
{
    public function execute(User $user, WorkspaceInvitation $invitation): void
    {
        Gate::forUser($user)->authorize('removeWorkspaceMember', $invitation->workspace);

        $invitation->delete();
    }
}

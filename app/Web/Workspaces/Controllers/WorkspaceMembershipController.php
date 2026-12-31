<?php

declare(strict_types=1);

namespace App\Web\Workspaces\Controllers;

use App\Actions\Jetstream\RemoveWorkspaceMember;
use App\Attributes\ActiveWorkspace;
use App\Models\User;
use App\Models\Workspace;
use Filament\Notifications\Notification;
use Illuminate\Container\Attributes\CurrentUser;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * The membership of the member who is signed in.
 */
final readonly class WorkspaceMembershipController
{
    public function destroy(#[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, RemoveWorkspaceMember $remove): Response
    {
        $remove->remove($user, $workspace, $user);

        Notification::make()->title(__('workspaces.notifications.leave_workspace.success'))->success()->send();

        return Inertia::location(route('filament.app.tenant'));
    }
}

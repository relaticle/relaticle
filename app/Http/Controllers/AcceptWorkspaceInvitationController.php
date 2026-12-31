<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Workspaces\Actions\JoinByInvitation;
use App\Domain\Workspaces\Actions\OpenInvitation;
use App\Domain\Workspaces\Data\OpenedInvitation;
use App\Domain\Workspaces\Enums\InvitationState;
use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * GET renders a confirm page and never mutates membership; POST is the only
 * action that joins. Invitations resolve solely by the opaque minted token.
 */
final readonly class AcceptWorkspaceInvitationController
{
    public function show(#[CurrentUser] User $user, string $token, OpenInvitation $open): View|Response|RedirectResponse
    {
        return $this->render($user, $token, $open->execute($user, $token));
    }

    public function store(#[CurrentUser] User $user, string $token, JoinByInvitation $join): RedirectResponse|Response|View
    {
        return $this->render($user, $token, $join->execute($user, $token));
    }

    private function render(User $user, string $token, OpenedInvitation $opened): View|Response|RedirectResponse
    {
        if ($opened->state === InvitationState::Joined && $opened->workspace instanceof Workspace) {
            return $this->redirectToWorkspace($opened->workspace, (string) $opened->notice);
        }

        if (! $opened->invitation instanceof WorkspaceInvitation) {
            return view('workspaces.accept-invitation', ['state' => $opened->state->value]);
        }

        $invitation = $opened->invitation;

        if ($opened->state === InvitationState::Deleting) {
            return response()->view('workspaces.workspace-deleting', ['workspaceName' => $invitation->workspace->name], 410);
        }

        if ($opened->state === InvitationState::WrongAccount) {
            return view('workspaces.accept-invitation', [
                'state' => $opened->state->value,
                'invitedEmail' => $invitation->email,
                'currentEmail' => $user->email,
                'workspaceName' => $invitation->workspace->name,
                'switchUrl' => route('workspace-invitations.token.switch', ['token' => $token]),
            ]);
        }

        return view('workspaces.accept-invitation', [
            'state' => $opened->state->value,
            'accountEmail' => $user->email,
            'workspaceName' => $invitation->workspace->name,
            'workspaceAvatarUrl' => $invitation->workspace->getFilamentAvatarUrl(),
            'inviterName' => $invitation->inviter?->name,
            'roleName' => WorkspaceRole::labelFor($invitation->role),
            'roleDescription' => WorkspaceRole::tryFrom($invitation->role)?->description(),
            'memberCount' => $invitation->workspace->memberCount(),
            'joinUrl' => route('workspace-invitations.token.join', ['token' => $token]),
        ]);
    }

    // getHomeUrl() resolves through the ambient tenant, not the request user, so
    // it must be primed when called from outside panel middleware.
    private function redirectToWorkspace(Workspace $workspace, string $message): RedirectResponse
    {
        Filament::setTenant($workspace, isQuiet: true);

        Notification::make()
            ->title($message)
            ->success()
            ->send();

        return redirect(Filament::getHomeUrl() ?? url()->getAppUrl());
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Workspaces\Actions;

use App\Domain\Workspaces\Data\OpenedInvitation;
use App\Domain\Workspaces\Enums\InvitationState;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use Illuminate\Support\Facades\Log;

/**
 * Follows the link of an invitation. It never joins: a member goes to the workspace, and everybody else learns where they stand.
 */
final readonly class OpenInvitation
{
    public function execute(User $user, string $token): OpenedInvitation
    {
        $invitation = WorkspaceInvitation::findByRawToken($token);
        $joined = $invitation instanceof WorkspaceInvitation ? null : $this->joinedThrough($token, $user);

        if ($joined instanceof Workspace) {
            return $this->enter($user, $joined);
        }

        if (! $invitation instanceof WorkspaceInvitation || $invitation->isExpired()) {
            Log::warning('Invalid or expired invitation accessed', ['invitation_id' => $invitation?->id]);

            return OpenedInvitation::expired();
        }

        if (! $invitation->isFor($user)) {
            Log::warning('Invitation email mismatch', ['invitation_id' => $invitation->id, 'user_id' => $user->id]);

            return OpenedInvitation::of(InvitationState::WrongAccount, $invitation);
        }

        if ($user->belongsToWorkspace($invitation->workspace)) {
            return $this->enter($user, $invitation->workspace);
        }

        return OpenedInvitation::of($invitation->workspace->isScheduledOnRequest() ? InvitationState::Deleting : InvitationState::Ready, $invitation);
    }

    private function joinedThrough(string $token, User $user): ?Workspace
    {
        $workspaceId = WorkspaceInvitation::acceptedWorkspaceId($token);

        return $user->belongsToWorkspaceId($workspaceId) ? Workspace::query()->find($workspaceId) : null;
    }

    private function enter(User $user, Workspace $workspace): OpenedInvitation
    {
        $user->switchWorkspace($workspace);

        return OpenedInvitation::joined($workspace, __('workspaces.accept.already_member', ['workspace' => $workspace->name]));
    }
}

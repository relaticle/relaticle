<?php

declare(strict_types=1);

namespace App\Web\Workspaces\Presenters;

use App\Domain\Workspaces\Queries\PendingInvitationsQuery;
use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\WorkspaceInvitation;

final readonly class InvitationCard
{
    public function __construct(private PendingInvitationsQuery $invitations) {}

    /**
     * The first invitation that waits for an answer.
     *
     * @return array{id: string, image: ?string, heading: string, text: string, email: string, members: string, role: ?string, accept: string}|null
     */
    public function for(User $user): ?array
    {
        $invitation = $this->invitations->for($user)->first();

        if (! $invitation instanceof WorkspaceInvitation) {
            return null;
        }

        $workspace = $invitation->workspace;
        $inviter = $invitation->inviter?->name;
        $members = $workspace->memberCount();

        return [
            'id' => $invitation->id,
            'image' => $workspace->getFilamentAvatarUrl(),
            'heading' => __('workspaces.accept.ready.heading', ['workspace' => $workspace->name]),
            'text' => __($inviter === null ? 'workspaces.accept.ready.body' : 'workspaces.accept.ready.body_with_inviter', [
                'inviter' => $inviter,
                'workspace' => $workspace->name,
                'role' => WorkspaceRole::labelFor($invitation->role),
            ]),
            'email' => $user->email,
            'members' => trans_choice('workspaces.invitation.members', $members, ['count' => $members]),
            'role' => WorkspaceRole::tryFrom($invitation->role)?->description(),
            'accept' => __('workspaces.accept.ready.action', ['workspace' => $workspace->name]),
        ];
    }
}

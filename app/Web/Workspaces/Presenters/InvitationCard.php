<?php

declare(strict_types=1);

namespace App\Web\Workspaces\Presenters;

use App\Domain\Workspaces\Queries\PendingInvitationsQuery;
use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;

final readonly class InvitationCard
{
    public function __construct(private PendingInvitationsQuery $invitations) {}

    /**
     * The first invitation that waits for an answer.
     *
     * @param  ?Workspace  $from  the workspace the member is in, which a new member has not
     * @return array{id: string, url: string, image: ?string, heading: string, text: string, email: string, members: string, role: ?string, accept: string}|null
     */
    public function for(User $user, ?Workspace $from): ?array
    {
        $invitation = $this->invitations->for($user)->first();

        if (! $invitation instanceof WorkspaceInvitation) {
            return null;
        }

        return [
            'id' => $invitation->id,
            'url' => $from instanceof Workspace
                ? route('filament.app.frame.pending-invitations.update', ['tenant' => $from, 'invitation' => $invitation->id])
                : route('filament.app.pending-invitations.update', $invitation->id),
            ...self::describe($invitation, $user),
        ];
    }

    /**
     * @return array{image: ?string, heading: string, text: string, email: string, members: string, role: ?string, accept: string}
     */
    public static function describe(WorkspaceInvitation $invitation, User $user): array
    {
        $workspace = $invitation->workspace;
        $inviter = $invitation->inviter?->name;
        $members = $workspace->memberCount();

        return [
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

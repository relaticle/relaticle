<?php

declare(strict_types=1);

namespace App\Domain\Workspaces\Actions;

use App\Actions\Jetstream\AcceptWorkspaceInvitation;
use App\Domain\Workspaces\Data\OpenedInvitation;
use App\Models\User;
use App\Models\WorkspaceInvitation;

/**
 * Joins the workspace an invitation link leads to. A link that no longer counts answers like one that is only opened.
 */
final readonly class JoinByInvitation
{
    public function __construct(private AcceptWorkspaceInvitation $accept, private OpenInvitation $open) {}

    public function execute(User $user, string $token): OpenedInvitation
    {
        $invitation = WorkspaceInvitation::findByRawToken($token);

        if (! $invitation instanceof WorkspaceInvitation || $invitation->isExpired() || ! $invitation->isFor($user) || $invitation->workspace->isScheduledOnRequest()) {
            return $this->open->execute($user, $token);
        }

        $workspace = $this->accept->execute($user, $invitation);

        return OpenedInvitation::joined($workspace, __('workspaces.accept.joined', ['workspace' => $workspace->name]));
    }
}

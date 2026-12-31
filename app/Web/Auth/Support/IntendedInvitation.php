<?php

declare(strict_types=1);

namespace App\Web\Auth\Support;

use App\Concerns\DetectsWorkspaceInvitation;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;

/**
 * The invitation whose link brought the visitor to the sign-in page.
 */
final readonly class IntendedInvitation
{
    use DetectsWorkspaceInvitation;

    public function find(): ?WorkspaceInvitation
    {
        return $this->getWorkspaceInvitationFromSession();
    }

    public function workspace(): ?Workspace
    {
        return $this->getInvitingWorkspace();
    }
}

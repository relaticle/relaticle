<?php

declare(strict_types=1);

namespace App\Domain\Workspaces\Data;

use App\Domain\Workspaces\Enums\InvitationState;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;

/**
 * Where the link of an invitation leads for the person who opened it.
 */
final readonly class OpenedInvitation
{
    private function __construct(
        public InvitationState $state,
        public ?WorkspaceInvitation $invitation = null,
        public ?Workspace $workspace = null,
        public ?string $notice = null,
    ) {}

    public static function of(InvitationState $state, WorkspaceInvitation $invitation): self
    {
        return new self($state, $invitation, $invitation->workspace);
    }

    public static function expired(): self
    {
        return new self(InvitationState::Expired);
    }

    public static function joined(Workspace $workspace, string $notice): self
    {
        return new self(InvitationState::Joined, workspace: $workspace, notice: $notice);
    }
}

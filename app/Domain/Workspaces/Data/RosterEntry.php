<?php

declare(strict_types=1);

namespace App\Domain\Workspaces\Data;

use App\Enums\WorkspaceRole;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Somebody with access to a workspace: a member, or a person who was invited and has not joined yet.
 */
final readonly class RosterEntry
{
    /** @param  ?User  $member  Null while the invitation waits. */
    public function __construct(
        public string $id,
        public string $email,
        public string $role,
        public bool $isOwner,
        public ?User $member,
        public ?CarbonImmutable $expiresAt,
    ) {}

    public function isExpired(): bool
    {
        return ! $this->member instanceof User && $this->expiresAt?->isFuture() !== true;
    }

    // The owner has no membership, and so no role.
    public function roleLabel(): string
    {
        return $this->isOwner ? __('workspaces.roles.owner.label') : WorkspaceRole::labelFor($this->role);
    }

    // The badge says which state an invitation is in, and this since or until when.
    public function subtitle(): ?string
    {
        if ($this->member instanceof User) {
            return $this->email;
        }

        if (! $this->expiresAt instanceof CarbonImmutable) {
            return null;
        }

        return __($this->isExpired() ? 'workspaces.table.expired_ago' : 'workspaces.table.expires_in', [
            'time' => $this->expiresAt->diffForHumans(syntax: CarbonInterface::DIFF_ABSOLUTE),
        ]);
    }
}

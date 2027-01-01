<?php

declare(strict_types=1);

namespace App\Domain\Workspaces\Support;

use App\Models\User;
use App\Models\WorkspaceInvitation;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Counts the addresses one inviter sends to, where a cap on one submission counts only that one.
 */
final readonly class InvitationPace
{
    public function retryAfter(User $inviter): ?int
    {
        $key = $this->key($inviter);

        return RateLimiter::tooManyAttempts($key, WorkspaceInvitation::MAX_INVITES_PER_WINDOW) ? RateLimiter::availableIn($key) : null;
    }

    public function count(User $inviter, int $addresses): void
    {
        RateLimiter::increment($this->key($inviter), WorkspaceInvitation::INVITE_WINDOW_SECONDS, $addresses);
    }

    private function key(User $inviter): string
    {
        return "invite-workspace-members:{$inviter->id}";
    }
}

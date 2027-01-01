<?php

declare(strict_types=1);

namespace App\Web\Auth\Support;

use App\Models\Workspace;
use App\Models\WorkspaceInvitation;

/**
 * The invitation whose link brought the visitor to the sign-in page.
 */
final readonly class IntendedInvitation
{
    public function find(): ?WorkspaceInvitation
    {
        $token = $this->intendedToken();

        return $token === null ? null : WorkspaceInvitation::findByRawToken($token);
    }

    /**
     * The workspace the visitor can still join, which a deleted one and an expired link are not.
     */
    public function workspace(): ?Workspace
    {
        $invitation = $this->find();

        if (! $invitation instanceof WorkspaceInvitation || $invitation->isExpired() || $invitation->workspace->isScheduledForDeletion()) {
            return null;
        }

        return $invitation->workspace;
    }

    private function intendedToken(): ?string
    {
        $path = parse_url((string) session('url.intended', ''), PHP_URL_PATH);
        $segments = is_string($path) ? explode('/', trim($path, '/')) : [];
        $index = array_search('invitations', $segments, true);

        return $index === false || ($segments[$index + 1] ?? '') === '' ? null : $segments[$index + 1];
    }
}

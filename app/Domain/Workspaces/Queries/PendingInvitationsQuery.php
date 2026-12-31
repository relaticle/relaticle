<?php

declare(strict_types=1);

namespace App\Domain\Workspaces\Queries;

use App\Models\User;
use App\Models\WorkspaceInvitation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * The invitations a user can still answer, the oldest first.
 */
final readonly class PendingInvitationsQuery
{
    /**
     * @return Collection<int, WorkspaceInvitation>
     */
    public function for(User $user): Collection
    {
        if (! $user->hasVerifiedEmail()) {
            return new Collection;
        }

        return WorkspaceInvitation::query()
            ->with(['workspace', 'inviter' => static fn (BelongsTo $inviter): BelongsTo => $inviter->withoutGlobalScopes()])
            ->whereRaw('lower(email) = ?', [Str::lower($user->email)])
            ->unexpired()
            ->whereDoesntHave('workspace', static fn (Builder $workspace): Builder => $workspace->scheduledForDeletion())
            ->oldest()
            ->get();
    }
}

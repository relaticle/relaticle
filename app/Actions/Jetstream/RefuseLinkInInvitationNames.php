<?php

declare(strict_types=1);

namespace App\Actions\Jetstream;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class RefuseLinkInInvitationNames
{
    // A bare domain passes, because companies name their workspace after one.
    private const string LINK = '~https?://|\bwww\.|[\pL\pN-]\.\pL{2,}/\S~iu';

    /** @throws ValidationException */
    public function execute(Workspace $workspace, ?User $inviter): void
    {
        if (! Str::isMatch(self::LINK, "{$workspace->name}\n{$inviter?->name}")) {
            return;
        }

        throw ValidationException::withMessages([
            'email' => __('workspaces.validation.link_in_name'),
        ])->errorBag('addWorkspaceMember');
    }
}

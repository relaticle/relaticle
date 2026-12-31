<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Services;

use App\Models\User;
use Illuminate\Support\Collection;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailShare;

final readonly class EmailSharingService
{
    /**
     * The current members an email is shared with, one row for each level.
     *
     * @return list<array{tier: string, shared_with: list<string>}>
     */
    public function rows(Email $email): array
    {
        return array_values($email->shares()
            ->whereIn('shared_with', User::query()->inWorkspace($email->workspace_id)->select('id'))
            ->get()
            ->groupBy('tier')
            ->map(static fn (Collection $shares, string $tier): array => ['tier' => $tier, 'shared_with' => array_values($shares->pluck('shared_with')->all())])
            ->all());
    }

    /**
     * @return array<string, string>
     */
    public function teammates(User $user): array
    {
        return User::query()
            ->inWorkspace($user->current_workspace_id)
            ->whereKeyNot($user->getKey())
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * Share a single email with a specific user at a given tier.
     */
    public function shareEmail(Email $email, User $sharedBy, User $sharedWith, EmailPrivacyTier $tier): EmailShare
    {
        return EmailShare::query()->updateOrCreate([
            'email_id' => $email->getKey(),
            'shared_with' => $sharedWith->getKey(),
        ], [
            'workspace_id' => $email->workspace_id,
            'shared_by' => $sharedBy->getKey(),
            'tier' => $tier->value,
        ]);
    }

    /**
     * Revoke a share.
     */
    public function revokeShare(Email $email, User $sharedWith): void
    {
        EmailShare::query()->where('email_id', $email->getKey())
            ->where('shared_with', $sharedWith->getKey())
            ->delete();
    }

    /**
     * Update an email's own privacy_tier.
     */
    public function setEmailTier(Email $email, EmailPrivacyTier $tier): void
    {
        $email->update([
            'privacy_tier' => $tier,
            'privacy_tier_customized' => true,
        ]);
    }
}

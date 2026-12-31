<?php

declare(strict_types=1);

namespace App\Domain\Onboarding\Queries;

use App\Actions\Onboarding\SaveOnboardingSharing;
use App\Enums\CreationSource;
use App\Models\People;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Models\Workspace;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Services\PrivacyService;

/**
 * The mailbox a member connected while setting up a workspace, and what it brought in so far.
 */
final readonly class SetupMailboxQuery
{
    public function __construct(private PrivacyService $privacy) {}

    public function connected(User $user, Workspace $workspace): ?ConnectedAccount
    {
        return ConnectedAccount::query()->newestConnectedFor($user, $workspace)->first();
    }

    public function sharingTier(?ConnectedAccount $mailbox): EmailPrivacyTier
    {
        $tier = $mailbox instanceof ConnectedAccount ? $this->privacy->tierForMailbox($mailbox) : EmailPrivacyTier::METADATA_ONLY;

        return in_array($tier, SaveOnboardingSharing::OFFERED_TIERS, true) ? $tier : EmailPrivacyTier::METADATA_ONLY;
    }

    public function peopleFound(Workspace $workspace): int
    {
        return People::query()
            ->withoutGlobalScope(WorkspaceScope::class)
            ->where('workspace_id', $workspace->getKey())
            ->where('creation_source', CreationSource::MAILBOX)
            ->count();
    }
}

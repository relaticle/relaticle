<?php

declare(strict_types=1);

namespace App\Domain\Onboarding\Support;

use App\Enums\WorkspaceSetupStep;
use App\Features\EmailIntegration;
use App\Models\User;
use App\Models\Workspace;
use App\Onboarding\MailboxProviderHint;
use App\Services\WorkspaceActivationFacts;
use Laravel\Pennant\Feature;
use Relaticle\EmailIntegration\Enums\EmailProvider;

/**
 * The mailboxes a new workspace offers to connect.
 */
final readonly class MailboxOffer
{
    public function __construct(private WorkspaceActivationFacts $facts) {}

    /**
     * @return list<string> the likely one first
     */
    public function providersFor(User $user): array
    {
        $configured = $this->configured();
        $likely = $this->likelyProviderFor($user);

        return $likely === null ? $configured : [$likely, ...array_values(array_diff($configured, [$likely]))];
    }

    public function likelyProviderFor(User $user): ?string
    {
        $hinted = MailboxProviderHint::for($user);

        return in_array($hinted, $this->configured(), true) ? $hinted : null;
    }

    public function isOpen(): bool
    {
        return Feature::active(EmailIntegration::class) && $this->configured() !== [];
    }

    public function canReturnTo(User $user, Workspace $workspace): bool
    {
        return $workspace->onboarding_step === WorkspaceSetupStep::UseCase
            && $this->isOpen()
            && ! $this->facts->hasConnectedMailbox($user, $workspace);
    }

    /**
     * @return list<string>
     */
    private function configured(): array
    {
        return array_values(array_map(
            static fn (EmailProvider $provider): string => $provider->value,
            array_filter(EmailProvider::cases(), static fn (EmailProvider $provider): bool => $provider->isConfigured()),
        ));
    }
}

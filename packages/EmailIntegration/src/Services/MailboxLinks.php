<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Services;

use App\Models\Workspace;
use Relaticle\EmailIntegration\Enums\EmailProvider;
use Relaticle\EmailIntegration\Support\MailboxOAuthWorkspace;

/**
 * The buttons that connect a mailbox, one for each provider this install has keys for.
 */
final readonly class MailboxLinks
{
    /**
     * @return list<array{provider: string, label: string, icon: string, url: string}>
     */
    public function of(Workspace $workspace, string $returnUrl): array
    {
        return array_values(array_map(static fn (EmailProvider $provider): array => [
            'provider' => $provider->value,
            'label' => __("filament/pages/email-accounts.actions.connect_{$provider->value}"),
            'icon' => svg($provider->getIcon(), 'size-4')->toHtml(),
            'url' => MailboxOAuthWorkspace::redirectUrl($provider->value, $workspace, $returnUrl),
        ], array_filter(EmailProvider::cases(), static fn (EmailProvider $provider): bool => $provider->isConfigured())));
    }
}

<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\ViewModels;

use App\Models\Workspace;
use App\Support\IconPath;
use App\Support\Words;
use Illuminate\Support\Facades\Config;
use Inertia\ProvidesInertiaProperties;
use Inertia\RenderContext;
use Relaticle\EmailIntegration\Enums\EmailBlocklistType;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Http\Presenters\EmailSettingsFrame;
use Relaticle\EmailIntegration\Http\Presenters\MailboxCard;
use Relaticle\EmailIntegration\Http\Presenters\SharingLevels;
use Relaticle\EmailIntegration\Http\Presenters\SignatureCards;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\EmailBlocklist;
use Relaticle\EmailIntegration\Services\PrivacyService;
use Relaticle\EmailIntegration\Support\SharingTierChangeConfirmation;

final readonly class MailboxViewModel implements ProvidesInertiaProperties
{
    public function __construct(
        private ConnectedAccount $mailbox,
        private Workspace $workspace,
        private EmailSettingsFrame $frame,
        private MailboxCard $card,
        private SignatureCards $signatures,
        private PrivacyService $privacy,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): array
    {
        return [
            ...$this->frame->of($context->request),
            'mailbox' => fn (): array => $this->card->of($this->mailbox, $this->workspace),
            'settings' => fn (): array => [
                'sharing_tier' => $this->privacy->tierForMailbox($this->mailbox),
                'sync_inbox' => $this->mailbox->sync_inbox,
                'sync_sent' => $this->mailbox->sync_sent,
                'hourly_send_limit' => (string) $this->mailbox->hourly_send_limit,
                'daily_send_limit' => (string) $this->mailbox->daily_send_limit,
            ],
            'levels' => SharingLevels::all(...),
            'confirmation' => $this->confirmation(...),
            'blocklist' => $this->blocklist(...),
            'signatures' => fn (): array => $this->signatures->of($this->mailbox->signatures()->with('connectedAccount')->latest()->orderBy('id')->get()),
            'tabIcons' => ['general' => IconPath::for('lucide-settings'), 'blocklist' => IconPath::for('lucide-ban'), 'signatures' => IconPath::for('lucide-square-pen')],
            'strings' => $this->strings(...),
        ];
    }

    /**
     * What is asked before others see more or less of the mailbox.
     *
     * @return array<string, mixed>
     */
    private function confirmation(): array
    {
        $phrase = SharingTierChangeConfirmation::phrase();

        return [
            'heading' => SharingTierChangeConfirmation::modalHeading(),
            'phrase' => $phrase,
            'label' => __('email/privacy-settings.sharing_confirmation.full_access_label', ['phrase' => $phrase]),
            'levels' => collect(EmailPrivacyTier::cases())->mapWithKeys(static fn (EmailPrivacyTier $tier): array => [$tier->value => [
                'description' => SharingTierChangeConfirmation::mailboxModalDescription($tier),
                'asksForPhrase' => SharingTierChangeConfirmation::requiresTypedConfirmation($tier),
            ]])->all(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function blocklist(): array
    {
        return array_values($this->mailbox->blocklist()->with('user')->latest()->orderBy('id')->get()->map(static fn (EmailBlocklist $entry): array => [
            'id' => $entry->getKey(),
            'address' => $entry->value,
            'type' => $entry->type->getLabel(),
            'includesSubdomains' => $entry->type === EmailBlocklistType::DOMAIN ? $entry->include_subdomains : null,
            'addedBy' => $entry->user->name ?? __('filament/pages/email-privacy-settings.blocklist.table.unknown_user'),
        ])->all());
    }

    /**
     * @return array<string, mixed>
     */
    private function strings(): array
    {
        return [
            'mailbox' => Words::of('filament/pages/email-account-settings'),
            'mailboxes' => Words::of('filament/pages/email-accounts'),
            'signature' => Words::of('filament/pages/email-signatures'),
            'table' => Words::of('filament/pages/email-privacy-settings.blocklist.table'),
            'limits' => [
                'hourly' => __('filament/pages/email-accounts.settings.hourly_send_limit.placeholder', ['default' => Config::integer('email-integration.outbox.defaults.hourly_send_limit')]),
                'daily' => __('filament/pages/email-accounts.settings.daily_send_limit.placeholder', ['default' => Config::integer('email-integration.outbox.defaults.daily_send_limit')]),
            ],
            ...$this->frame->words(),
        ];
    }
}

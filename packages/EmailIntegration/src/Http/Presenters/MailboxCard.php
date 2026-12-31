<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Presenters;

use App\Models\Workspace;
use Illuminate\Support\Number;
use Relaticle\EmailIntegration\Filament\Pages\EmailAccountSettingsPage;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Support\MailboxOAuthWorkspace;

/**
 * A mailbox with its state, in the list of a member and over its own settings.
 */
final readonly class MailboxCard
{
    /**
     * @return array<string, mixed>
     */
    public function of(ConnectedAccount $mailbox, Workspace $workspace): array
    {
        return [
            'id' => $mailbox->getKey(),
            'email' => $mailbox->email_address,
            'icon' => svg($mailbox->provider->getIcon(), 'size-full')->toHtml(),
            'capabilities' => $mailbox->capabilitiesLabel(),
            'isDefault' => $mailbox->is_default,
            'isSyncing' => $mailbox->showsSyncProgress(),
            'progress' => $mailbox->showsSyncProgressOnAccountsPage() ? $this->progress($mailbox) : null,
            'status' => $this->status($mailbox),
            'cannotSend' => $mailbox->hasSend() ? null : __('filament/emails/composer.grant_send.heading', ['email' => $mailbox->email_address]).' '.__('filament/emails/composer.grant_send.description'),
            'urls' => [
                'settings' => EmailAccountSettingsPage::getUrl(['account' => $mailbox->getKey()]),
                'reconnect' => MailboxOAuthWorkspace::redirectUrl($mailbox->provider->value, $workspace),
            ],
        ];
    }

    /**
     * How far the import is. Until the size of the mailbox is known, it says how many emails came in.
     *
     * @return array<string, mixed>
     */
    private function progress(ConnectedAccount $mailbox): array
    {
        $percent = $mailbox->syncDisplayPercent();

        if ($percent !== null) {
            return [
                'percent' => $percent,
                'text' => __('filament/pages/email-accounts.importing_percent', ['percent' => $percent]),
                'shows' => $mailbox->showsMailboxHistoryImportPercent() || $mailbox->showsCalendarSyncProgress() || $mailbox->isEmailSyncing(),
            ];
        }

        $imported = $mailbox->syncEmailsProcessedCount();

        return ['percent' => null, 'text' => trans_choice('filament/pages/email-accounts.importing_count', $imported, ['count' => Number::format($imported)]), 'shows' => $imported > 0];
    }

    /**
     * @return array<string, mixed>
     */
    private function status(ConnectedAccount $mailbox): array
    {
        $synced = $mailbox->last_synced_at === null ? null : __('filament/pages/email-accounts.synced_at', ['time' => $mailbox->last_synced_at->diffForHumans()]);

        if ($mailbox->hasSyncError()) {
            return ['label' => __('filament/pages/email-accounts.sync_error.badge'), 'tone' => 'warning', 'isFine' => false, 'hint' => $mailbox->syncErrorReason() ?? $synced];
        }

        return [
            'label' => $mailbox->isActive() ? __('filament/pages/email-accounts.in_sync') : $mailbox->status->getLabel(),
            'tone' => $mailbox->status->getColor(),
            'isFine' => $mailbox->isActive(),
            'hint' => $synced,
        ];
    }
}

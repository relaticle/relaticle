<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\ViewModels;

use App\Contracts\Billing;
use App\Enums\WorkspaceCapability;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Words;
use Inertia\ProvidesInertiaProperties;
use Inertia\RenderContext;
use Relaticle\EmailIntegration\Filament\Pages\EmailAccountsPage;
use Relaticle\EmailIntegration\Http\Presenters\EmailSettingsFrame;
use Relaticle\EmailIntegration\Http\Presenters\MailboxCard;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Services\MailboxLinks;

final readonly class MailboxesViewModel implements ProvidesInertiaProperties
{
    public function __construct(
        private User $user,
        private Workspace $workspace,
        private EmailSettingsFrame $frame,
        private MailboxCard $card,
        private MailboxLinks $links,
        private Billing $billing,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): array
    {
        return [
            ...$this->frame->of($context->request),
            'sections' => fn (): array => $this->frame->sections(EmailSettingsFrame::ACCOUNTS),
            'mailboxes' => fn (): array => ConnectedAccount::query()->ownedBy($this->user, $this->workspace)->defaultFirst()->get()
                ->map(fn (ConnectedAccount $mailbox): array => $this->card->of($mailbox, $this->workspace))->all(),
            // Without room for one more mailbox, the page says so in place of the buttons.
            'connect' => fn (): ?array => $this->workspace->hasMailboxCapacity() ? $this->links->of($this->workspace, EmailAccountsPage::getUrl()) : null,
            'limit' => fn (): ?array => $this->workspace->hasMailboxCapacity() ? null : ['message' => $this->workspace->mailboxLimitMessage(), 'upgradeUrl' => $this->upgradeUrl()],
            'strings' => fn (): array => [
                'mailboxes' => Words::of('filament/pages/email-accounts'),
                'sections' => __('filament/pages/email-privacy-settings.tabs.aria'),
                ...$this->frame->words(),
            ],
        ];
    }

    private function upgradeUrl(): ?string
    {
        return $this->user->hasWorkspaceCapability($this->workspace->getKey(), WorkspaceCapability::BillingManage) ? $this->billing->url($this->workspace) : null;
    }
}

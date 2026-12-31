<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Billing\Http\ViewModels;

use App\Attributes\ActiveWorkspace;
use App\Enums\BillingStatus;
use App\Enums\Plan;
use App\Enums\WorkspaceCapability;
use App\Models\User;
use App\Models\Workspace;
use Filament\Facades\Filament;
use Illuminate\Container\Attributes\CurrentUser;
use Inertia\ProvidesInertiaProperties;
use Inertia\RenderContext;
use Relaticle\Cloud\Billing\Http\Support\CheckoutReturn;
use Relaticle\Cloud\Billing\Http\Support\PublicPage;
use Relaticle\Cloud\Billing\Queries\InactiveTrialWorkspacesQuery;
use Relaticle\Cloud\Billing\UpgradeOffers;

final readonly class PausedBillingViewModel implements ProvidesInertiaProperties
{
    public function __construct(
        #[CurrentUser] private User $user,
        #[ActiveWorkspace] private Workspace $workspace,
        private UpgradeOffers $offers,
        private InactiveTrialWorkspacesQuery $inactive,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): array
    {
        return [
            'isActivating' => fn (): bool => CheckoutReturn::isActivating($context->request, $this->workspace),
            'heading' => $this->heading(...),
            'body' => fn (): string => collect([
                $this->canManage() ? $this->ownerBody() : $this->memberBody(),
                $this->workspace->hasConnectedMailbox() ? __('cloud::billing.paused.mailbox_sync') : null,
            ])->filter()->implode(' '),
            'restart' => $this->restart(...),
            'offer' => fn (): mixed => $this->offers->for($this->user, $this->workspace),
            'workspaces' => $this->otherWorkspaces(...),
            'help' => fn (): ?array => $this->canManage() && $this->lapsedPlan() instanceof Plan ? null : [
                'canExtendTrial' => $this->canManage() && $this->workspace->canExtendTrial(),
                'contactUrl' => PublicPage::url('contact'),
            ],
            'urls' => ['privacy' => PublicPage::url('policy.show'), 'signOut' => Filament::getLogoutUrl()],
            'strings' => $this->words(),
        ];
    }

    private function heading(): string
    {
        $plan = $this->lapsedPlan();

        return $plan instanceof Plan
            ? __('cloud::billing.paused.heading.managed_ended', ['plan' => $plan->marketingLabel()])
            : __("cloud::billing.paused.heading.{$this->workspace->billingStatus()->value}", ['workspace' => $this->workspace->name]);
    }

    private function ownerBody(): string
    {
        $plan = $this->lapsedPlan();
        $text = match (true) {
            $plan instanceof Plan => 'owner_body_managed',
            $this->workspace->billingStatus() === BillingStatus::NoSubscription => 'owner_body_free',
            $this->isDeletedWhenInactive() => 'owner_body_trial',
            default => 'owner_body',
        };

        return __("cloud::billing.paused.{$text}", ['workspace' => $this->workspace->name, 'plan' => $plan?->marketingLabel()]);
    }

    private function memberBody(): string
    {
        $plan = $this->lapsedPlan();
        $owner = $this->workspace->owner;
        $text = match (true) {
            ! $owner instanceof User => 'member_body_ownerless',
            $plan instanceof Plan => 'member_body_managed',
            $this->isDeletedWhenInactive() => 'member_body_trial',
            default => 'member_body',
        };

        return __("cloud::billing.paused.{$text}", ['workspace' => $this->workspace->name, 'owner' => $owner?->name, 'plan' => $plan?->marketingLabel()]);
    }

    /**
     * @return array{label: string, url: string}|null
     */
    private function restart(): ?array
    {
        $plan = $this->lapsedPlan();

        return $plan instanceof Plan && $this->canManage() ? [
            'label' => __('cloud::billing.paused.restart_managed', ['plan' => $plan->marketingLabel()]),
            'url' => PublicPage::url('contact', ['plan' => $plan->value]),
        ] : null;
    }

    /**
     * @return list<array{name: string, image: string, url: string}>
     */
    private function otherWorkspaces(): array
    {
        return array_values($this->user->allWorkspaces()
            ->reject(fn (Workspace $other): bool => $other->is($this->workspace))
            ->map(static fn (Workspace $other): array => [
                'name' => $other->name,
                'image' => Filament::getTenantAvatarUrl($other),
                'url' => (string) Filament::getUrl($other),
            ])
            ->all());
    }

    private function lapsedPlan(): ?Plan
    {
        return $this->workspace->billingStatus() === BillingStatus::SubscriptionEnded ? $this->workspace->lapsedManagedPlan() : null;
    }

    private function isDeletedWhenInactive(): bool
    {
        return ! $this->workspace->isScheduledForDeletion() && $this->inactive->isEligible($this->workspace);
    }

    private function canManage(): bool
    {
        return $this->user->hasWorkspaceCapability($this->workspace->getKey(), WorkspaceCapability::BillingManage);
    }

    /**
     * @return array<string, string>
     */
    private function words(): array
    {
        return [
            'title' => __('billing.title'),
            'activating' => __('cloud::billing.upgrade.activating'),
            'delayed_title' => __('cloud::billing.upgrade.activation_delayed_title'),
            'delayed_body' => __('cloud::billing.upgrade.activation_delayed_body'),
            'continue' => __('cloud::billing.paused.continue'),
            'switch' => __('cloud::billing.paused.switch'),
            'help' => __('cloud::billing.paused.help'),
            'extend' => __('cloud::billing.paused.extend'),
            'contact' => __('cloud::billing.paused.contact'),
            'copyright' => __('cloud::billing.paused.copyright', ['year' => now()->year]),
            'privacy' => __('cloud::billing.paused.privacy'),
            'sign_out' => __('cloud::billing.paused.sign_out'),
        ];
    }
}

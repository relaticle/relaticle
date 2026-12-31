<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Billing\Http\ViewModels;

use App\Attributes\ActiveWorkspace;
use App\Contracts\Billing as BillingContract;
use App\Data\SubscriptionEnding;
use App\Enums\BillingStatus;
use App\Enums\Plan;
use App\Enums\WorkspaceCapability;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Words;
use App\Web\Settings\Presenters\SettingsMenu;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Request;
use Illuminate\Support\Number;
use Inertia\ProvidesInertiaProperties;
use Inertia\RenderContext;
use Laravel\Cashier\Subscription;
use Relaticle\Cloud\Billing\CreditPackCatalog;
use Relaticle\Cloud\Billing\Http\Presenters\CreditsCard;
use Relaticle\Cloud\Billing\Http\Presenters\PlanCards;
use Relaticle\Cloud\Billing\Http\Support\CheckoutReturn;
use Relaticle\Cloud\Billing\Http\Support\PublicPage;
use Relaticle\Cloud\Billing\Jobs\RefreshRenewal;
use Relaticle\Cloud\Billing\Queries\BillingSummaryQuery;
use Relaticle\Cloud\Billing\Queries\CreditGrantsQuery;
use Relaticle\Cloud\Marketing\Enums\ContactInquiry;

final readonly class BillingViewModel implements ProvidesInertiaProperties
{
    public const string KEEP_SUBSCRIPTION = 'keepSubscription';

    public function __construct(
        #[CurrentUser] private User $user,
        #[ActiveWorkspace] private Workspace $workspace,
        private SettingsMenu $menu,
        private BillingContract $billing,
        private BillingSummaryQuery $summary,
        private CreditGrantsQuery $grants,
        private CreditPackCatalog $packs,
        private CreditsCard $credits,
        private PlanCards $plans,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): array
    {
        $request = $context->request;

        return [
            'menu' => fn (): array => $this->menu->siblings(),
            'waiting' => fn (): array => [
                'plan' => CheckoutReturn::isActivating($request, $this->workspace),
                'credits' => $this->grants->isPending($this->workspace, $request->string('credits')->toString()),
            ],
            // Asks Stripe for a renewal nobody remembers, so it comes before the summary that names it.
            'ending' => fn (): ?array => $this->ending($request),
            'summary' => fn (): array => $this->summary($request),
            'credits' => fn (): ?array => $this->credits->of($this->workspace),
            'packs' => $this->packs(...),
            'alerts' => $this->alerts(...),
            'askOwner' => fn (): ?string => $this->canManage() || ! $this->workspace->owner instanceof User
                ? null
                : (string) __('cloud::billing.member.ask_owner', ['owner' => $this->workspace->owner->name]),
            'managed' => $this->managed(...),
            'offer' => fn (): ?array => $this->canManage() && ! $this->hasGrantedPlan() && ! $this->isPastDue() && ! $this->hasSubscription()
                ? $this->plans->of($this->workspace)
                : null,
            'enterprise' => fn (): ?array => $this->enterprise($request),
            'strings' => $this->words(),
        ];
    }

    /**
     * @return array{plan: string, status: string, tone: string, headline: string, card: ?string, canOpenPortal: bool}
     */
    private function summary(Request $request): array
    {
        $summary = $this->summary->forWorkspace($this->workspace, $this->canManage());

        if ($summary->refreshSubscriptionId !== null && ! $request->prefetch()) {
            dispatch(new RefreshRenewal($summary->refreshSubscriptionId));
        }

        return [
            'plan' => $summary->plan,
            'status' => $summary->status,
            'tone' => $summary->tone,
            'headline' => $summary->headline,
            'card' => $summary->card,
            'canOpenPortal' => $this->canManage() && $this->hasSubscription() && ! $this->isPastDue() && ! $this->hasGrantedPlan(),
        ];
    }

    /**
     * @return list<array{key: string, label: string}>
     */
    private function packs(): array
    {
        if (! $this->canManage() || ! $this->billing->sellsCredits($this->workspace)) {
            return [];
        }

        return array_values(collect($this->packs->purchasable())
            ->map(static fn (array $pack, string $key): array => ['key' => $key, 'label' => __('cloud::billing.packs.buy', ['credits' => Number::format($pack['credits'])])])
            ->all());
    }

    /**
     * @return array{keepLabel: string, heading: string, terms: string, isAsked: bool}|null
     */
    private function ending(Request $request): ?array
    {
        $ending = $this->canManage() ? $this->billing->subscriptionEnding($this->workspace) : null;

        return $ending instanceof SubscriptionEnding ? [
            'keepLabel' => $ending->keepLabel,
            'heading' => $ending->heading,
            'terms' => $ending->terms,
            'isAsked' => $request->query('action') === self::KEEP_SUBSCRIPTION,
        ] : null;
    }

    /**
     * @return list<array{kind: 'due'|'overdue'|'ending', title: string, body: string}>
     */
    private function alerts(): array
    {
        $isManaged = $this->isManaged();
        $isOverdue = $this->workspace->managedSubscription()?->pastDue() ?? false;
        $subscription = $this->workspace->subscription();
        $words = ['plan' => $this->summary->forWorkspace($this->workspace, $this->canManage())->plan, 'date' => $subscription?->ends_at?->isoFormat('ll')];

        return array_values(array_filter([
            $this->isPastDue() && ! $isOverdue ? [
                'kind' => 'due',
                'title' => __('cloud::billing.manage.past_due_title'),
                'body' => __($isManaged ? 'cloud::billing.managed.previous_subscription_past_due' : 'cloud::billing.manage.past_due_body'),
            ] : null,
            $isOverdue && $this->canManage() ? [
                'kind' => 'overdue',
                'title' => __('cloud::billing.managed.overdue_title', $words),
                'body' => __('cloud::billing.managed.overdue_body', ['button' => __('cloud::billing.manage.button')]),
            ] : null,
            $subscription?->onGracePeriod() ?? false ? [
                'kind' => 'ending',
                'title' => __('cloud::billing.manage.cancel_scheduled_title'),
                'body' => __(match (true) {
                    $isManaged => 'cloud::billing.managed.previous_subscription_canceling',
                    $this->workspace->hosted_free_grandfathered_at !== null => 'cloud::billing.manage.cancel_scheduled_legacy_body',
                    default => 'cloud::billing.manage.cancel_scheduled_body',
                }, $words),
            ] : null,
        ]));
    }

    /**
     * @return array{title: string, body: ?string, contactUrl: string, canOpenPortal: bool}|null
     */
    private function managed(): ?array
    {
        if (! $this->canManage() || ! $this->hasGrantedPlan()) {
            return null;
        }

        $isEnterprise = $this->workspace->currentPlan() === Plan::Enterprise;

        return [
            'title' => __($isEnterprise ? 'cloud::billing.enterprise.title' : 'cloud::billing.managed.title'),
            'body' => $isEnterprise ? (string) __('cloud::billing.enterprise.body') : null,
            'contactUrl' => PublicPage::url('contact'),
            'canOpenPortal' => $this->workspace->managedSubscription() instanceof Subscription || ($this->hasSubscription() && ! $this->isPastDue()),
        ];
    }

    /**
     * @return array{price: string, body: string, contactUrl: string}|null
     */
    private function enterprise(Request $request): ?array
    {
        $isBusy = $this->isPastDue() || $this->workspace->subscription()?->onGracePeriod() === true || CheckoutReturn::isActivating($request, $this->workspace);

        return $this->canManage() && ! $isBusy && $this->workspace->currentPlan() !== Plan::Enterprise ? [
            'price' => ContactInquiry::Enterprise->price(),
            'body' => __('cloud::billing.enterprise.tagline').' '.__('cloud::billing.enterprise.terms'),
            'contactUrl' => PublicPage::url('contact', ['plan' => ContactInquiry::Enterprise->value]),
        ] : null;
    }

    private function canManage(): bool
    {
        return $this->user->hasWorkspaceCapability($this->workspace->getKey(), WorkspaceCapability::BillingManage);
    }

    private function isManaged(): bool
    {
        return $this->workspace->currentPlan()?->isManaged() ?? false;
    }

    // A plan we gave the workspace ourselves, such as Enterprise, has nothing to buy.
    private function hasGrantedPlan(): bool
    {
        return $this->isManaged() || (! $this->workspace->subscription() instanceof Subscription && ! $this->workspace->onGenericTrial() && $this->workspace->currentPlan() instanceof Plan);
    }

    private function isPastDue(): bool
    {
        return $this->workspace->billingStatus() === BillingStatus::PastDue;
    }

    private function hasSubscription(): bool
    {
        return $this->isPastDue() || $this->workspace->subscription()?->valid() === true;
    }

    /**
     * @return array<string, mixed>
     */
    private function words(): array
    {
        return [
            'title' => __('billing.title'),
            'usage' => ['title' => __('cloud::billing.usage.title'), 'available' => __('cloud::billing.usage.available_label'), 'empty' => __('cloud::billing.usage.empty')],
            'packs' => Words::of('cloud::billing.packs'),
            'portal' => __('cloud::billing.manage.button'),
            'keep_dismiss' => __('cloud::billing.keep.dismiss'),
            'upgrade' => [
                'heading' => __('cloud::billing.upgrade.heading'),
                'per_workspace' => __('cloud::billing.per_workspace'),
                'per_month' => __('cloud::billing.per_month'),
                'interval' => __('Billing interval'),
                'yearly' => __('cloud::billing.yearly'),
                'monthly' => __('cloud::billing.monthly'),
                'showing_yearly' => __('Showing yearly prices'),
                'showing_monthly' => __('Showing monthly prices'),
                'activating' => __('cloud::billing.upgrade.activating'),
                'delayed_title' => __('cloud::billing.upgrade.activation_delayed_title'),
                'delayed_body' => __('cloud::billing.upgrade.activation_delayed_body'),
            ],
            'trial' => ['start' => __('cloud::billing.trial.start_button'), 'no_card' => __('cloud::billing.trial.no_card')],
            'enterprise' => ['title' => __('billing.plans.enterprise'), 'contact' => __('cloud::billing.enterprise.contact'), 'manage' => __('cloud::billing.enterprise.manage')],
        ];
    }
}

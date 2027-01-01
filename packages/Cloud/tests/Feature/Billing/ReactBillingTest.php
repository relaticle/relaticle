<?php

declare(strict_types=1);

use App\Enums\DeletionReason;
use App\Enums\Plan;
use App\Features\Billing as BillingFeature;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Support\Header;
use Inertia\Testing\AssertableInertia;
use Laravel\Cashier\Subscription;
use Laravel\Pennant\Feature;
use Relaticle\Chat\Enums\AiCreditType;
use Relaticle\Chat\Models\AiCreditBalance;
use Relaticle\Chat\Models\AiCreditTransaction;
use Relaticle\Cloud\Billing\Actions\CreateCreditPackCheckout;
use Relaticle\Cloud\Billing\Actions\ExtendEndedTrial;
use Relaticle\Cloud\Billing\Actions\GrantPurchasedCredits;
use Relaticle\Cloud\Billing\Actions\KeepWorkspaceSubscription;
use Relaticle\Cloud\Billing\Actions\OpenBillingPortal;
use Relaticle\Cloud\Billing\Actions\StartProTrial;
use Relaticle\Cloud\Billing\CreditPackCatalog;
use Relaticle\Cloud\Billing\Data\Renewal;
use Relaticle\Cloud\Billing\Http\Controllers\BillingController;
use Relaticle\Cloud\Billing\Http\Controllers\BillingPortalController;
use Relaticle\Cloud\Billing\Http\Controllers\CancellationController;
use Relaticle\Cloud\Billing\Http\Controllers\CreditPackCheckoutController;
use Relaticle\Cloud\Billing\Http\Controllers\PausedBillingController;
use Relaticle\Cloud\Billing\Http\Controllers\TrialController;
use Relaticle\Cloud\Billing\Http\Controllers\TrialExtensionController;
use Relaticle\Cloud\Billing\Http\Middleware\ServePausedBilling;
use Relaticle\Cloud\Billing\Http\Presenters\CreditsCard;
use Relaticle\Cloud\Billing\Http\Presenters\PlanCards;
use Relaticle\Cloud\Billing\Http\Support\CheckoutReturn;
use Relaticle\Cloud\Billing\Http\Support\PaymentPage;
use Relaticle\Cloud\Billing\Http\Support\PublicPage;
use Relaticle\Cloud\Billing\Http\ViewModels\BillingViewModel;
use Relaticle\Cloud\Billing\Http\ViewModels\PausedBillingViewModel;
use Relaticle\Cloud\Billing\Jobs\RefreshRenewal;
use Relaticle\Cloud\Billing\Queries\BillingSummaryQuery;
use Relaticle\Cloud\Billing\Queries\CreditGrantsQuery;
use Relaticle\Cloud\Billing\StripeBilling;
use Relaticle\Cloud\Entitlements\PlanEntitlements;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Tests\Helpers\StripeRecorder;

mutates(
    BillingController::class,
    BillingPortalController::class,
    BillingSummaryQuery::class,
    BillingViewModel::class,
    CancellationController::class,
    CheckoutReturn::class,
    CreateCreditPackCheckout::class,
    CreditGrantsQuery::class,
    CreditPackCatalog::class,
    CreditPackCheckoutController::class,
    CreditsCard::class,
    ExtendEndedTrial::class,
    KeepWorkspaceSubscription::class,
    OpenBillingPortal::class,
    PausedBillingController::class,
    PausedBillingViewModel::class,
    PaymentPage::class,
    PlanCards::class,
    PlanEntitlements::class,
    PublicPage::class,
    ServePausedBilling::class,
    StartProTrial::class,
    StripeBilling::class,
    TrialController::class,
    TrialExtensionController::class,
);

beforeEach(function (): void {
    $this->travelTo('2026-11-13 10:00:00');
    withHostedBilling();
    Queue::fake([RefreshRenewal::class]);
    config()->set('app.url', 'https://marketing.test');
    config()->set('cashier.secret', 'sk_test_fake');
    config()->set('services.stripe.prices', ['pro_monthly' => 'price_pro_monthly', 'pro_yearly' => 'price_pro_yearly', 'scale_monthly' => 'price_scale_monthly', 'scale_yearly' => 'price_scale_yearly']);
    config()->set('services.stripe.products.enterprise', 'prod_enterprise');
    config()->set('services.stripe.credit_packs', ['small' => ['price' => 'price_credits', 'credits' => 1000]]);
    $this->stripe = StripeRecorder::install();

    $this->owner = User::factory()->withWorkspace()->create(['name' => 'Ada Lovelace']);
    $this->workspace = $this->owner->currentWorkspace;
    $this->workspace->forceFill(['name' => 'Quiet Hill', 'stripe_id' => 'cus_fake', 'hosted_free_grandfathered_at' => now()->subYear()])->save();
    $this->actingAs($this->owner);
    $this->page = "/app/{$this->workspace->slug}/billing";
    $this->frame = "/app/{$this->workspace->slug}/frame";

    $this->state = function (array $workspace): void {
        $this->workspace->refresh()->forceFill(['hosted_free_grandfathered_at' => null, ...$workspace])->save();
    };
    $this->subscribe = function (string $status = 'active', array $more = [], string $type = 'default', string $product = 'prod_pro'): Subscription {
        $subscription = $this->workspace->subscriptions()->create(['type' => $type, 'stripe_id' => "sub_{$type}", 'stripe_status' => $status, 'stripe_price' => 'price_pro_monthly', 'quantity' => 1, ...$more]);
        $subscription->items()->create(['stripe_id' => "si_{$type}", 'stripe_product' => $product, 'stripe_price' => 'price_pro_monthly', 'quantity' => 1]);
        ($this->remember)($type);

        return $subscription;
    };
    $this->remember = fn (string $type, array $more = []): bool => Cache::forever(Renewal::cacheKey("sub_{$type}"), ['renews_at' => now()->addDays(17)->getTimestamp(), 'amount' => 4900, 'amount_due' => null, 'currency' => 'usd', 'card_brand' => 'visa', 'card_last4' => '4242', ...$more]);
    $this->forget = fn (string $type): bool => Cache::forget(Renewal::cacheKey("sub_{$type}"));
    $this->pay = fn (Subscription $subscription): bool => DB::table('paid_subscriptions')->insert(['stripe_id' => $subscription->stripe_id, 'invoice_id' => 'in_paid', 'paid_at' => now()]);
    $this->balance = fn (int $left, int $used, int $bought = 0): AiCreditBalance => tap(
        AiCreditBalance::query()->firstOrNew(['workspace_id' => $this->workspace->getKey()]),
        fn (AiCreditBalance $balance) => $balance->forceFill(['credits_remaining' => $left, 'credits_used' => $used, 'purchased_credits' => $bought, 'period_starts_at' => now()->startOfMonth(), 'period_ends_at' => now()->addDays(17)])->save(),
    );
    $this->join = function (string $role): User {
        $member = User::factory()->create();
        $this->workspace->users()->attach($member, ['role' => $role]);
        $member->switchWorkspace($this->workspace);

        return $member;
    };
});

afterEach(fn () => StripeRecorder::uninstall());

$paused = ['plan' => Plan::Baseline, 'pro_trial_used_at' => '2026-10-20 10:00:00', 'paused_at' => '2026-11-03 10:00:00'];

it('shows a subscriber the plan, the next charge and the credits', function (): void {
    ($this->state)(['plan' => Plan::Enterprise]);
    ($this->subscribe)('active', [], 'managed', 'prod_enterprise');
    ($this->balance)(740, 10260, 740);

    $this->get($this->page)->assertOk()->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('Billing/Index')
        ->where('summary', ['plan' => 'Enterprise', 'status' => 'Managed', 'tone' => 'gray', 'headline' => 'Renews Nov 30, 2026 · $49', 'card' => 'Visa ending in 4242', 'canOpenPortal' => false])
        ->where('credits', ['available' => '740', 'meter' => ['percent' => 100, 'text' => '10,000 of 10,000 monthly credits used'], 'elsewhere' => null, 'total' => '10,260 credits used this period', 'hint' => 'Resets Nov 30, 2026', 'purchased' => 'Includes 740 purchased credits that never expire'])
        ->where('packs', [['key' => 'small', 'label' => 'Buy 1,000 credits']])
        ->where('managed.title', 'Enterprise plan')
        ->where('managed.canOpenPortal', true)
        ->where('alerts', [])
        ->where('offer', null)
        ->where('enterprise', null)
        ->where('waiting', ['plan' => false, 'credits' => false])
        ->where('menu', fn (Collection $links): bool => $links->pluck('isActive', 'label')->all() === ['General' => false, 'Members' => false, 'Custom attributes' => false, 'Email and Calendar' => false, 'Import History' => false, 'Activity' => false, 'Billing' => true]));
});

it('names the plan, its state, the next charge and the card', function (Closure $arrange, array $summary, ?string $beside): void {
    $arrange->call($this);
    [$plan, $status, $tone, $headline, $card, $canOpenPortal] = $summary;

    $page = $this->get($this->page)->assertOk();

    expect($page->inertiaProps('summary'))->toBe(['plan' => $plan, 'status' => $status, 'tone' => $tone, 'headline' => __($headline), 'card' => $card, 'canOpenPortal' => $canOpenPortal])
        ->and(array_keys(array_filter(['offer' => $page->inertiaProps('offer'), 'managed' => $page->inertiaProps('managed')])))->toBe($beside === null ? [] : [$beside]);
})->with([
    'the free plan of an early workspace' => [
        fn () => null,
        ['Legacy Cloud Free', 'Grandfathered', 'gray', 'cloud::billing.legacy_free.tagline', null, false], 'offer',
    ],
    'a trial' => [
        fn () => ($this->state)(['plan' => Plan::Pro, 'trial_ends_at' => now()->addDays(9)]),
        ['Cloud Pro', 'Trial', 'primary', 'Pro trial active (9 days left)', null, false], 'offer',
    ],
    'the last hours of a trial' => [
        fn () => ($this->state)(['plan' => Plan::Pro, 'trial_ends_at' => now()->addHours(6)]),
        ['Cloud Pro', 'Trial', 'primary', 'Pro trial active (1 day left)', null, false], 'offer',
    ],
    'a trial of a workspace without a paid plan' => [
        fn () => ($this->state)(['plan' => Plan::Baseline, 'trial_ends_at' => now()->addDays(9)]),
        ['Cloud Pro', 'Trial', 'primary', 'Pro trial active (9 days left)', null, false], 'offer',
    ],
    'a subscription' => [
        function (): void {
            ($this->state)(['plan' => Plan::Pro]);
            ($this->subscribe)();
        },
        ['Cloud Pro', 'Active', 'success', 'Renews Nov 30, 2026 · $49', 'Visa ending in 4242', true], null,
    ],
    'a subscription of a workspace without a paid plan' => [
        function (): void {
            ($this->state)(['plan' => Plan::Baseline]);
            ($this->subscribe)('active', ['stripe_price' => null]);
        },
        ['Cloud Pro', 'Active', 'success', 'Renews Nov 30, 2026 · $49', 'Visa ending in 4242', true], null,
    ],
    'a subscription before its first charge' => [
        function (): void {
            ($this->state)(['plan' => Plan::Pro]);
            ($this->subscribe)('trialing', ['trial_ends_at' => now()->addDays(17)]);
        },
        ['Cloud Pro', 'Trial', 'primary', 'First charge on Nov 30, 2026 · $49', 'Visa ending in 4242', true], null,
    ],
    'a first charge nobody has the amount of' => [
        function (): void {
            ($this->state)(['plan' => Plan::Pro]);
            ($this->subscribe)('trialing', ['stripe_price' => 'price_pro_yearly', 'trial_ends_at' => now()->addDays(9)]);
            ($this->forget)('default');
        },
        ['Cloud Pro', 'Trial', 'primary', 'First charge on Nov 22, 2026', null, true], null,
    ],
    'a first charge without a date' => [
        function (): void {
            ($this->state)(['plan' => Plan::Pro]);
            ($this->subscribe)('trialing');
            ($this->forget)('default');
        },
        ['Cloud Pro', 'Trial', 'primary', 'cloud::billing.trial.active_title', null, true], null,
    ],
    'a canceled subscription, with the date of the trial still ahead' => [
        function (): void {
            ($this->state)(['plan' => Plan::Pro, 'trial_ends_at' => now()->addDays(14)]);
            ($this->subscribe)('active', ['ends_at' => now()->addDays(12)]);
        },
        ['Cloud Pro', 'Canceling', 'warning', 'Ends on Nov 25, 2026', 'Visa ending in 4242', true], null,
    ],
    'a canceled Scale subscription after we took the plan away' => [
        function (): void {
            ($this->state)(['plan' => Plan::Baseline]);
            ($this->subscribe)('active', ['stripe_price' => 'price_scale_monthly', 'ends_at' => now()->addDays(12)]);
        },
        ['Cloud Scale', 'Canceling', 'warning', 'Ends on Nov 25, 2026', 'Visa ending in 4242', true], null,
    ],
    'a payment that failed' => [
        function (): void {
            ($this->state)(['plan' => Plan::Pro]);
            ($this->subscribe)('past_due');
        },
        ['Cloud Pro', 'Past due', 'danger', 'cloud::billing.manage.past_due_tagline', 'Visa ending in 4242', false], null,
    ],
    'a payment that failed, and what is owed' => [
        function (): void {
            ($this->state)(['plan' => Plan::Pro]);
            ($this->subscribe)('past_due');
            ($this->remember)('default', ['amount_due' => 2900]);
        },
        ['Cloud Pro', 'Past due', 'danger', 'A payment of $29 failed. Stripe is retrying.', 'Visa ending in 4242', false], null,
    ],
    'Enterprise we gave' => [
        fn () => ($this->state)(['plan' => Plan::Enterprise]),
        ['Enterprise', 'Managed', 'gray', 'cloud::billing.managed.tagline', null, false], 'managed',
    ],
    'Enterprise we gave after a subscription ended' => [
        function (): void {
            ($this->state)(['plan' => Plan::Enterprise]);
            ($this->subscribe)('canceled', ['ends_at' => now()->subDay()]);
        },
        ['Enterprise', 'Managed', 'gray', 'cloud::billing.managed.tagline', null, false], 'managed',
    ],
    'Pro we gave' => [
        fn () => ($this->state)(['plan' => Plan::Pro]),
        ['Cloud Pro', 'Managed', 'gray', 'cloud::billing.pro_plan.tagline', null, false], 'managed',
    ],
    'Pro we gave to an early workspace' => [
        fn () => ($this->state)(['plan' => Plan::Pro, 'hosted_free_grandfathered_at' => now()->subYear()]),
        ['Cloud Pro', 'Managed', 'gray', 'cloud::billing.pro_plan.tagline', null, false], 'managed',
    ],
    'Enterprise billed in place of a canceled subscription' => [
        function (): void {
            ($this->state)(['plan' => Plan::Enterprise]);
            ($this->subscribe)('canceled', ['ends_at' => now()->subDay(), 'created_at' => now()->subMonth()]);
            ($this->subscribe)('active', [], 'managed', 'prod_enterprise');
        },
        ['Enterprise', 'Managed', 'gray', 'Renews Nov 30, 2026 · $49', 'Visa ending in 4242', false], 'managed',
    ],
    'Enterprise set to end' => [
        function (): void {
            ($this->state)(['plan' => Plan::Enterprise]);
            ($this->subscribe)('active', ['ends_at' => now()->addDays(10)], 'managed', 'prod_enterprise');
        },
        ['Enterprise', 'Managed', 'gray', 'Ends on Nov 23, 2026', 'Visa ending in 4242', false], 'managed',
    ],
    'Enterprise with an overdue invoice' => [
        function (): void {
            ($this->state)(['plan' => Plan::Enterprise]);
            ($this->subscribe)('past_due', [], 'managed', 'prod_enterprise');
        },
        ['Enterprise', 'Past due', 'danger', 'cloud::billing.managed.tagline_portal', 'Visa ending in 4242', false], 'managed',
    ],
    'Pro we gave beside an invoice for a plan the workspace does not have' => [
        function (): void {
            ($this->state)(['plan' => Plan::Pro]);
            ($this->subscribe)('past_due', [], 'managed', 'prod_enterprise');
        },
        ['Cloud Pro', 'Managed', 'gray', 'cloud::billing.pro_plan.tagline', null, false], 'managed',
    ],
]);

it('offers the plans to an owner without a subscription', function (): void {
    ($this->balance)(300, 0);

    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('offer.legacy.title', 'Your Legacy Cloud Free access is protected')
        ->where('offer.canStartTrial', true)
        ->where('offer.trialNotice', null)
        ->where('offer.plans.0.name', 'pro')
        ->where('offer.plans.0.tagline', __('cloud::billing.pro_plan.tagline'))
        ->where('offer.plans.0.button', 'Upgrade to Cloud Pro')
        ->where('offer.plans.0.features', fn (Collection $features): bool => str_starts_with((string) $features->first(), '2,000 AI credits a month') && $features->contains('REST API and MCP server'))
        ->where('offer.plans.0.yearly.price', '$'.Plan::Pro->yearlyPricePerMonth())
        ->where('offer.plans.0.monthly.price', '$'.Plan::Pro->monthlyPrice())
        ->where('offer.plans.1.name', 'scale')
        ->where('offer.plans.1.badge', 'Recommended')
        ->where('managed', null)
        ->where('packs', [])
        ->where('enterprise.price', 'From $20,000 / year')
        ->where('enterprise.body', __('cloud::billing.enterprise.tagline').' '.__('cloud::billing.enterprise.terms'))
        ->where('enterprise.contactUrl', 'https://marketing.test/contact?plan=enterprise'));

    $this->workspace->forceFill(['pro_trial_used_at' => now()->subYear()])->save();

    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('offer.canStartTrial', false)
        ->where('offer.plans.0.button', 'Upgrade to Cloud Pro'));

    ($this->state)(['plan' => Plan::Pro, 'trial_ends_at' => now()->addDays(9), 'pro_trial_used_at' => now()->subDays(5)]);

    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('offer.legacy', null)
        ->where('offer.canStartTrial', false)
        ->where('offer.trialNotice', 'Your card will not be charged until your trial ends on Nov 22, 2026')
        ->where('offer.plans.0.button', 'Subscribe now')
        ->where('packs', [])
        ->where('credits.hint', __('cloud::billing.usage.awaiting_payment')));
});

it('measures the credits against what the workspace gets each month', function (Closure $arrange, array $balance, array $expected): void {
    $arrange->call($this);
    ($this->balance)(...$balance);

    expect($this->get($this->page)->inertiaProps('credits'))->toMatchArray($expected);
})->with([
    'Pro with credits left' => [
        fn () => ($this->state)(['plan' => Plan::Pro]), [500, 75, 200],
        ['available' => '500', 'meter' => ['percent' => 4, 'text' => '75 of 2,000 monthly credits used'], 'total' => null, 'hint' => 'Resets Nov 30, 2026', 'purchased' => 'Includes 200 purchased credits that never expire'],
    ],
    'Pro that spends the credits it bought' => [
        fn () => ($this->state)(['plan' => Plan::Pro]), [150, 2050, 150],
        ['available' => '150', 'meter' => ['percent' => 100, 'text' => '2,000 of 2,000 monthly credits used'], 'total' => '2,050 credits used this period'],
    ],
    'a paid subscription' => [
        function (): void {
            ($this->state)(['plan' => Plan::Pro]);
            ($this->pay)(($this->subscribe)());
        }, [2360, 640, 1000],
        ['available' => '2,360', 'meter' => ['percent' => 32, 'text' => '640 of 2,000 monthly credits used'], 'total' => null, 'hint' => 'Resets Nov 30, 2026'],
    ],
    'a subscription nobody has paid yet' => [
        function (): void {
            ($this->state)(['plan' => Plan::Pro]);
            ($this->subscribe)();
        }, [225, 75],
        ['available' => '225', 'meter' => ['percent' => 25, 'text' => '75 of 300 trial credits used']],
    ],
    'a renewal that failed' => [
        function (): void {
            ($this->state)(['plan' => Plan::Pro]);
            ($this->pay)(($this->subscribe)('past_due'));
        }, [0, 300],
        ['available' => '0', 'meter' => ['percent' => 100, 'text' => '300 of 300 monthly credits used'], 'total' => null],
    ],
    'Enterprise beside an older subscription that failed' => [
        function (): void {
            ($this->state)(['plan' => Plan::Enterprise]);
            ($this->subscribe)('past_due');
        }, [9900, 100],
        ['available' => '9,900', 'meter' => ['percent' => 1, 'text' => '100 of 10,000 monthly credits used']],
    ],
]);

it('names the workspace that uses the trial credits of the account', function (): void {
    $other = Workspace::factory()->create(['user_id' => $this->owner->getKey(), 'name' => 'Loud Valley']);
    ($this->state)(['plan' => Plan::Pro, 'trial_ends_at' => now()->addDays(9), 'pro_trial_used_at' => now()->subDays(5)]);
    ($this->balance)(0, 0);
    DB::table('trial_credit_grants')->updateOrInsert(['user_id' => $this->owner->getKey()], ['workspace_id' => $other->getKey()]);

    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('credits.meter', null)
        ->where('credits.hint', null)
        ->where('credits.elsewhere', fn (string $text): bool => str_contains($text, 'already in use on Loud Valley')));

    DB::table('trial_credit_grants')->where('user_id', $this->owner->getKey())->update(['workspace_id' => (string) Str::ulid()]);

    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('credits.meter', null)
        ->where('credits.elsewhere', __('cloud::billing.usage.budget_elsewhere_deleted')));
});

it('sells the credit packs that have a price to a workspace that pays', function (): void {
    ($this->state)(['plan' => Plan::Pro]);
    $subscription = ($this->subscribe)();
    config()->set('services.stripe.credit_packs', ['small' => ['price' => 'price_small', 'credits' => 1000], 'medium' => ['price' => null, 'credits' => 2000], 'large' => ['price' => 'price_large', 'credits' => 5000]]);
    $packs = fn (): array => $this->get($this->page)->inertiaProps('packs');

    expect($packs())->toBe([]);

    ($this->pay)($subscription);
    expect($packs())->toBe([['key' => 'small', 'label' => 'Buy 1,000 credits'], ['key' => 'large', 'label' => 'Buy 5,000 credits']]);

    config()->set('services.stripe.credit_packs', ['small' => ['price' => null, 'credits' => 1000]]);
    expect($packs())->toBe([]);
});

it('warns about a payment that failed and a plan that ends', function (array $state, string $status, array $more, array $alert): void {
    ($this->state)($state);
    ($this->subscribe)($status, $more);
    [$kind, $title, $body] = $alert;

    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('alerts', [['kind' => $kind, 'title' => $title, 'body' => __($body)]])
        ->where('offer', null)
        ->where('enterprise', null)
        ->where('summary.canOpenPortal', $kind === 'ending'));
})->with([
    'past due' => [['plan' => Plan::Pro], 'past_due', [], ['due', 'Payment issue', 'cloud::billing.manage.past_due_body']],
    'canceled' => [
        ['plan' => Plan::Pro], 'active', ['ends_at' => '2026-11-30 10:00:00'],
        ['ending', 'Cancellation scheduled', 'Cloud Pro stays active until Nov 30, 2026. After that, workspace access pauses.'],
    ],
    'canceled, after we took the plan away' => [
        ['plan' => Plan::Baseline], 'active', ['ends_at' => '2026-11-30 10:00:00'],
        ['ending', 'Cancellation scheduled', 'Cloud Pro stays active until Nov 30, 2026. After that, workspace access pauses.'],
    ],
    'canceled, in an early workspace' => [
        ['plan' => Plan::Pro, 'hosted_free_grandfathered_at' => '2025-11-13 10:00:00'], 'active', ['ends_at' => '2026-11-30 10:00:00'],
        ['ending', 'Cancellation scheduled', 'Cloud Pro stays active until Nov 30, 2026. Then this workspace returns to its grandfathered Free plan.'],
    ],
]);

it('keeps the plan we gave clear of the older subscription beside it', function (string $status, array $more, array $alert): void {
    ($this->state)(['plan' => Plan::Enterprise, 'trial_ends_at' => now()->addDays(5)]);
    ($this->subscribe)($status, $more);
    [$kind, $body] = $alert;

    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->has('alerts', 1)
        ->where('alerts.0.kind', $kind)
        ->where('alerts.0.body', __($body))
        ->where('summary.plan', 'Enterprise')
        ->where('summary.status', 'Managed')
        ->where('managed.title', 'Enterprise plan')
        ->where('ending', null)
        ->where('offer', null));
})->with([
    'canceled' => ['active', ['ends_at' => '2026-11-30 10:00:00'], ['ending', 'Your previous subscription ends on Nov 30, 2026. Your current plan is unchanged.']],
    'past due' => ['past_due', [], ['due', 'cloud::billing.managed.previous_subscription_past_due']],
]);

it('asks the owner to pay the overdue invoice of a plan we gave, and shows a member only the plan', function (): void {
    ($this->state)(['plan' => Plan::Enterprise]);
    ($this->subscribe)('past_due', [], 'managed', 'prod_enterprise');

    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('alerts', [['kind' => 'overdue', 'title' => 'Your Enterprise invoice is overdue', 'body' => __('cloud::billing.managed.overdue_body', ['button' => 'Manage subscription'])]])
        ->where('managed.canOpenPortal', true));

    $this->actingAs(($this->join)('member'))->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('alerts', [])
        ->where('summary.plan', 'Enterprise')
        ->where('summary.headline', __('cloud::billing.managed.tagline'))
        ->where('askOwner', 'Billing is managed by Ada Lovelace, the workspace owner.')
        ->where('managed', null));
});

it('opens the portal of a plan we gave only when Stripe bills it', function (Closure $arrange, bool $canOpenPortal, array $expected): void {
    $arrange->call($this);

    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('managed.contactUrl', 'https://marketing.test/contact')
        ->where('managed.canOpenPortal', $canOpenPortal)
        ->where('offer', null)
        ->where('alerts', [])
        ->whereAll($expected));
})->with([
    'Enterprise without a bill' => [
        fn () => ($this->state)(['plan' => Plan::Enterprise]), false,
        ['managed.title' => 'Enterprise plan', 'managed.body' => fn (?string $body): bool => $body === __('cloud::billing.enterprise.body'), 'enterprise' => null],
    ],
    'Pro without a bill' => [
        fn () => ($this->state)(['plan' => Plan::Pro]), false,
        ['managed.title' => 'Your plan is managed by Relaticle', 'managed.body' => null, 'enterprise.price' => 'From $20,000 / year'],
    ],
    'Pro beside a bill for another plan' => [
        function (): void {
            ($this->state)(['plan' => Plan::Pro]);
            ($this->subscribe)('past_due', [], 'managed', 'prod_enterprise');
        }, false,
        ['managed.title' => 'Your plan is managed by Relaticle', 'managed.body' => null],
    ],
    'Enterprise with a bill' => [
        function (): void {
            ($this->state)(['plan' => Plan::Enterprise]);
            ($this->subscribe)('active', [], 'managed', 'prod_enterprise');
        }, true,
        ['managed.title' => 'Enterprise plan', 'enterprise' => null],
    ],
]);

it('shows a member who pays for the workspace and nothing to press', function (string $role): void {
    ($this->state)(['plan' => Plan::Pro]);
    ($this->subscribe)('active', ['ends_at' => now()->addDays(17)]);

    $this->actingAs(($this->join)($role))->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('askOwner', 'Billing is managed by Ada Lovelace, the workspace owner.')
        ->where('summary.canOpenPortal', false)
        ->where('ending', null)
        ->where('packs', [])
        ->where('offer', null)
        ->where('managed', null)
        ->where('enterprise', null));

    ($this->state)(['plan' => Plan::Enterprise]);
    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('packs', [])->where('managed', null));
})->with(['admin', 'member', 'viewer']);

it('keeps every button of billing from a member', function (string $role): void {
    ($this->state)(['plan' => Plan::Pro]);
    $subscription = ($this->subscribe)('active', ['ends_at' => now()->addDays(17)]);
    $this->actingAs(($this->join)($role));

    $this->postJson("{$this->frame}/billing/portal")->assertForbidden();
    $this->deleteJson("{$this->frame}/billing/cancellation")->assertForbidden();
    $this->postJson("{$this->frame}/checkout", ['plan' => 'pro', 'interval' => 'yearly'])->assertForbidden();
    expect($subscription->fresh()->onGracePeriod())->toBeTrue();

    $this->workspace->subscriptions()->delete();
    ($this->state)(['plan' => Plan::Baseline, 'hosted_free_grandfathered_at' => now()]);
    $this->postJson("{$this->frame}/billing/trial")->assertForbidden();
    $this->postJson("{$this->frame}/checkout", ['plan' => 'pro', 'interval' => 'yearly'])->assertForbidden();

    ($this->state)(['pro_trial_used_at' => now()->subDays(20)]);
    $this->postJson("{$this->frame}/billing/trial-extension")->assertForbidden();
    expect($this->workspace->fresh())
        ->plan->toBe(Plan::Baseline)
        ->trial_ends_at->toBeNull()
        ->trial_extended_at->toBeNull();

    ($this->state)(['plan' => Plan::Enterprise]);
    $this->postJson("{$this->frame}/billing/credits", ['pack' => 'small'])->assertForbidden();

    expect($this->stripe->requests)->toBe([]);
})->with(['admin', 'member', 'viewer']);

it('opens the portal Stripe keeps for the plan', function (Plan $plan, ?string $configuration, array $expected): void {
    ($this->state)(['plan' => $plan]);
    config()->set('services.stripe.portal_configurations.managed', $configuration);

    $this->postJson("{$this->frame}/billing/portal")->assertExactJson(['url' => 'https://billing.stripe.com/p/session/test']);

    expect($this->stripe->paramsFor('/billing_portal/sessions'))->toBe(['customer' => 'cus_fake', 'return_url' => url($this->page), ...$expected]);
})->with([
    'a plan we gave' => [Plan::Enterprise, 'bpc_managed', ['configuration' => 'bpc_managed']],
    'a plan we gave, without a portal of its own' => [Plan::Enterprise, null, []],
    'a plan the workspace bought' => [Plan::Pro, 'bpc_managed', []],
]);

it('sells credits to the owner of a plan we gave', function (Plan $plan): void {
    ($this->state)(['plan' => $plan]);

    $this->postJson("{$this->frame}/billing/credits", ['pack' => 'small'])->assertExactJson(['url' => 'https://checkout.stripe.com/c/pay/cs_test_fake']);

    expect($this->stripe->paramsFor('/checkout/sessions')['line_items'][0])->toMatchArray(['price' => 'price_credits']);
})->with([Plan::Pro, Plan::Enterprise]);

it('says so when Stripe gives no page', function (): void {
    ($this->state)(['plan' => Plan::Pro]);
    $this->stripe->respondTo('/billing_portal/sessions', ['error' => ['type' => 'invalid_request_error', 'message' => 'No such customer']], 400);

    $this->postJson("{$this->frame}/billing/portal")->assertOk()->assertJsonPath('notice.title', __('cloud::billing.errors.checkout_failed'))->assertJsonMissingPath('url');
    $this->postJson("{$this->frame}/billing/credits", ['pack' => 'none'])->assertOk()->assertJsonPath('notice.status', 'danger')->assertJsonMissingPath('url');
});

it('sells no credits before the first payment or while the workspace is paused', function (array $state): void {
    ($this->state)($state);

    $this->postJson("{$this->frame}/billing/credits", ['pack' => 'small'])->assertForbidden();

    expect($this->stripe->requests)->toBe([]);
})->with([
    'a trial' => [['plan' => Plan::Pro, 'trial_ends_at' => '2026-11-22 10:00:00', 'pro_trial_used_at' => '2026-11-08 10:00:00']],
    'a trial that is over' => [['plan' => Plan::Baseline, 'trial_ends_at' => '2026-11-12 10:00:00', 'pro_trial_used_at' => '2026-10-29 10:00:00']],
]);

it('starts one trial', function (): void {
    $start = fn (): TestResponse => $this->from($this->page)->post("{$this->frame}/billing/trial");

    $start()->assertRedirect($this->page)->assertInertiaFlash('toast', ['status' => 'success', 'title' => 'Your Pro trial is active. Enjoy!']);
    expect($this->workspace->fresh())
        ->plan->toBe(Plan::Pro)
        ->onGenericTrial()->toBeTrue();
    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('credits.available', '300')
        ->where('credits.meter.text', '0 of 300 trial credits used')
        ->where('credits.hint', __('cloud::billing.usage.awaiting_payment')));

    $start()->assertInertiaFlash('toast', ['status' => 'danger', 'title' => 'This workspace is not eligible for another trial.']);

    ($this->state)(['plan' => Plan::Baseline, 'trial_ends_at' => null, 'hosted_free_grandfathered_at' => now()->subYear()]);
    $start()->assertInertiaFlash('toast.status', 'danger');
    expect($this->workspace->fresh())
        ->plan->toBe(Plan::Baseline)
        ->onGenericTrial()->toBeFalse();
});

it('refuses a trial to a paused workspace', function (): void {
    ($this->state)(['plan' => Plan::Baseline, 'pro_trial_used_at' => null]);

    $this->from($this->page)->post("{$this->frame}/billing/trial")->assertInertiaFlash('toast.status', 'danger');

    expect($this->workspace->fresh())
        ->trial_ends_at->toBeNull()
        ->pro_trial_used_at->toBeNull();
});

it('takes a cancellation back and asks at once behind the link of the email', function (): void {
    ($this->state)(['plan' => Plan::Pro]);
    $subscription = ($this->subscribe)('active', ['ends_at' => now()->addDays(17)]);
    ($this->remember)('default', ['amount' => 3190]);
    $this->stripe->respondTo('/v1/subscriptions/', ['id' => $subscription->stripe_id, 'object' => 'subscription', 'status' => 'active', 'items' => ['object' => 'list', 'data' => []]]);

    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('ending.isAsked', false));
    $this->get("{$this->page}?action=keepSubscription")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('ending', ['keepLabel' => 'Keep Cloud Pro', 'heading' => 'Keep Cloud Pro?', 'terms' => 'Cloud Pro renews on Nov 30, 2026 at $31.90 a month. We charge the card on file then. You can cancel again anytime before.', 'isAsked' => true]));

    $this->from($this->page)->delete("{$this->frame}/billing/cancellation")->assertRedirect($this->page)->assertInertiaFlash('toast', ['status' => 'success', 'title' => 'Cloud Pro renews on Nov 30, 2026']);
    $sent = collect($this->stripe->allParamsFor('POST /v1/subscriptions/sub_default'));
    expect($subscription->fresh()->ends_at)->toBeNull()
        ->and($sent->first()['cancel_at_period_end'])->toBe('false')
        ->and($sent->pluck('metadata.kept_by_user_id')->filter()->all())->toBe([1 => (string) $this->owner->getKey()]);

    $this->from($this->page)->delete("{$this->frame}/billing/cancellation")->assertInertiaFlash('toast.title', __('cloud::billing.keep.failed'));
    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('ending', null));
});

it('waits for a payment until it has arrived', function (): void {
    $this->get("{$this->page}?checkout=success")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('waiting', ['plan' => true, 'credits' => false])
        ->where('enterprise', null));

    ($this->state)(['plan' => Plan::Enterprise]);
    $this->get("{$this->page}?checkout=success")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('waiting.plan', false)
        ->where('summary.status', 'Managed'));

    ($this->state)(['plan' => Plan::Pro]);
    ($this->subscribe)();
    $this->get("{$this->page}?checkout=success&credits=cs_test_1")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('waiting', ['plan' => false, 'credits' => true]));
    $this->get("{$this->page}?credits=anything")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('waiting.credits', false));

    $arrive = fn (Workspace $workspace): AiCreditTransaction => AiCreditTransaction::query()->forceCreate(['workspace_id' => $workspace->getKey(), 'user_id' => $this->owner->getKey(), 'type' => AiCreditType::Purchase, 'model' => 'stripe', 'input_tokens' => 0, 'output_tokens' => 0, 'credits_charged' => 0, 'idempotency_key' => GrantPurchasedCredits::IDEMPOTENCY_PREFIX.'cs_test_1', 'created_at' => now()]);
    $arrive(Workspace::factory()->create());
    $this->get("{$this->page}?credits=cs_test_1")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('waiting.credits', true));

    $arrive($this->workspace);
    $this->get("{$this->page}?credits=cs_test_1")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('waiting.credits', false));
});

it('asks Stripe for the next charge once, and not for a page read ahead of its click', function (Plan $plan, string $type, string $product, string $headline): void {
    ($this->state)(['plan' => $plan]);
    ($this->subscribe)('active', [], $type, $product);
    ($this->forget)($type);

    $this->get($this->page, ['Purpose' => 'prefetch'])->assertOk();
    Queue::assertNotPushed(RefreshRenewal::class);

    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('summary.headline', __($headline)));
    Queue::assertPushedTimes(RefreshRenewal::class, 1);
    Queue::assertPushed(RefreshRenewal::class, fn (RefreshRenewal $job): bool => $job->stripeSubscriptionId === "sub_{$type}");
})->with([
    'a plan the workspace bought' => [Plan::Pro, 'default', 'prod_pro', 'cloud::billing.manage.auto_renews'],
    'a plan we gave' => [Plan::Enterprise, 'managed', 'prod_enterprise', 'cloud::billing.managed.tagline_portal'],
]);

it('speaks the language of the member, on the page and in its links to the website', function (): void {
    $this->owner->forceFill(['locale' => 'de'])->save();
    ($this->balance)(500, 0);

    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('strings.title', 'Abrechnung')
        ->where('credits.hint', 'Wird am 30. Nov 2026 zurückgesetzt')
        ->where('enterprise.contactUrl', 'https://marketing.test/de/contact?plan=enterprise'));

    ($this->state)(['plan' => Plan::Enterprise]);
    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('managed.contactUrl', 'https://marketing.test/de/contact'));

    ($this->state)(['plan' => Plan::Baseline, 'pro_trial_used_at' => now()->subDays(20)]);
    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component(PausedBillingController::PAGE)
        ->where('help.contactUrl', 'https://marketing.test/de/contact')
        ->where('urls.privacy', 'https://marketing.test/de/privacy-policy'));
});

it('gives the page of a paused workspace a document of its own', function () use ($paused): void {
    ($this->state)($paused);

    $this->get($this->page)->assertOk()->assertViewIs('standalone')->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component(PausedBillingController::PAGE)
        ->where('heading', 'Your Pro trial has ended')
        ->where('body', 'Subscribe to reopen Quiet Hill. Your records are safe for now. If no one signs in for 60 days, we delete the workspace.')
        ->where('isActivating', false)
        ->where('offer.url', url("{$this->frame}/checkout"))
        ->where('offer.plans.0.name', 'pro')
        ->missing('offer.canStartTrial')
        ->where('help', ['canExtendTrial' => true, 'contactUrl' => 'https://marketing.test/contact'])
        ->where('restart', null)
        ->where('urls', ['privacy' => 'https://marketing.test/privacy-policy', 'signOut' => route('app.logout')])
        ->missing('credits')
        ->missing('packs')
        ->missing('frame'));

    $visit = [Header::INERTIA => 'true', Header::VERSION => inertia()->getVersion()];
    $this->get($this->page, $visit)->assertConflict()->assertHeader(Header::LOCATION, url($this->page));
    $this->get($this->page, [...$visit, Header::PARTIAL_COMPONENT => PausedBillingController::PAGE, Header::PARTIAL_ONLY => 'isActivating'])->assertOk()->assertJsonPath('props.isActivating', false);
});

it('leads from the paused page to the workspace once it is open', function (): void {
    $home = route('app.home', $this->workspace);
    $this->get("{$this->page}?checkout=reopened")->assertRedirect($home);

    $this->get("{$this->page}?checkout=reopened", [Header::INERTIA => 'true', Header::VERSION => inertia()->getVersion(), Header::PARTIAL_COMPONENT => PausedBillingController::PAGE, Header::PARTIAL_ONLY => 'isActivating'])
        ->assertConflict()
        ->assertHeader(Header::LOCATION, $home);
});

it('waits on the paused page for the payment that opens the workspace', function (string $checkout) use ($paused): void {
    ($this->state)($paused);

    $this->get("{$this->page}?checkout={$checkout}")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component(PausedBillingController::PAGE)
        ->where('isActivating', true)
        ->where('strings.delayed_title', 'Activation is taking longer than usual'));
})->with(['reopened', 'success']);

it('says on the paused page who can open the workspace again', function (Closure $arrange, bool $isOwner, array $expected) use ($paused): void {
    ($this->state)($paused);
    $arrange->call($this);
    $this->actingAs($isOwner ? $this->owner : ($this->join)('admin'));

    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->whereAll($expected));
})->with([
    'a member' => [
        fn () => null, false,
        ['body' => 'Ada Lovelace owns Quiet Hill and can reopen it by subscribing. If no one signs in for 60 days, we delete it.', 'offer' => null, 'restart' => null, 'help.canExtendTrial' => false],
    ],
    'a member, with a mailbox' => [
        fn () => ConnectedAccount::factory()->create(['workspace_id' => $this->workspace->getKey(), 'user_id' => $this->owner->getKey()]), false,
        ['body' => 'Ada Lovelace owns Quiet Hill and can reopen it by subscribing. If no one signs in for 60 days, we delete it. Email and calendar sync are paused too, and resume once the workspace reopens.'],
    ],
    'a member, with bought credits' => [
        fn () => AiCreditTransaction::factory()->create(['workspace_id' => $this->workspace->getKey(), 'type' => AiCreditType::Purchase]), false,
        ['body' => 'Ada Lovelace owns Quiet Hill and can reopen it by subscribing. Your records are safe.'],
    ],
    'a member, after the owner left' => [
        fn () => $this->owner->delete(), false,
        ['body' => 'Quiet Hill no longer has an owner who can subscribe. Talk to us to reopen it. Your records are safe.', 'offer' => null, 'help.canExtendTrial' => false],
    ],
    'the owner, with a mailbox' => [
        fn () => ConnectedAccount::factory()->create(['workspace_id' => $this->workspace->getKey(), 'user_id' => $this->owner->getKey()]), true,
        ['body' => 'Subscribe to reopen Quiet Hill. Your records are safe for now. If no one signs in for 60 days, we delete the workspace. Email and calendar sync are paused too, and resume once the workspace reopens.'],
    ],
    'the owner, with bought credits' => [
        fn () => AiCreditTransaction::factory()->create(['workspace_id' => $this->workspace->getKey(), 'type' => AiCreditType::Purchase]), true,
        ['body' => 'Subscribe to reopen Quiet Hill. Your records are safe, and nothing has been deleted.'],
    ],
    'the owner, in the first minutes after the trial' => [
        fn () => ($this->state)(['plan' => Plan::Pro, 'trial_ends_at' => now()->subHour(), 'pro_trial_used_at' => now()->subDays(14), 'paused_at' => null]), true,
        ['heading' => 'Your Pro trial has ended', 'body' => 'Subscribe to reopen Quiet Hill. Your records are safe, and nothing has been deleted.', 'offer.plans.0.name' => 'pro', 'help.canExtendTrial' => false],
    ],
    'the owner, after a trial we extended before' => [
        fn () => ($this->state)(['trial_extended_at' => now()->subDays(8)]), true,
        ['heading' => 'Your Pro trial has ended', 'offer.plans.0.name' => 'pro', 'help.canExtendTrial' => false],
    ],
    'the owner, while we count down to delete an unused workspace' => [
        fn () => ($this->state)(['scheduled_deletion_at' => now()->addDays(14), 'deletion_reason' => DeletionReason::Inactivity]), true,
        ['body' => 'Subscribe to reopen Quiet Hill. Your records are safe, and nothing has been deleted.', 'help.canExtendTrial' => true],
    ],
    'the owner, after asking to delete the workspace' => [
        fn () => ($this->state)(['scheduled_deletion_at' => now()->addDays(30), 'deletion_reason' => DeletionReason::Requested]), true,
        ['body' => 'Subscribe to reopen Quiet Hill. Your records are safe, and nothing has been deleted.', 'help.canExtendTrial' => false],
    ],
    'the owner, after a checkout nobody finished' => [
        fn () => ($this->subscribe)('incomplete_expired'), true,
        ['heading' => 'Your Pro trial has ended'],
    ],
    'the owner, after the plan we gave ended' => [
        fn () => ($this->subscribe)('canceled', ['ends_at' => now()->subDay()], 'managed', 'prod_enterprise'), true,
        ['heading' => 'Your Enterprise plan has ended', 'body' => 'Talk to us to restart Enterprise for Quiet Hill. Your records are safe, and nothing has been deleted.', 'restart' => ['label' => 'Restart Enterprise', 'url' => 'https://marketing.test/contact?plan=enterprise'], 'offer.plans.0.name' => 'pro', 'help' => null],
    ],
    'the owner, after a subscription that followed the plan we gave' => [
        function (): void {
            ($this->subscribe)('canceled', ['ends_at' => now()->subMonth()], 'managed', 'prod_enterprise');
            ($this->subscribe)('canceled', ['ends_at' => now()->subDay()]);
        }, true,
        ['heading' => 'Your Cloud subscription has ended', 'restart' => null],
    ],
    'a member, after the plan we gave ended' => [
        fn () => ($this->subscribe)('canceled', ['ends_at' => now()->subDay()], 'managed', 'prod_enterprise'), false,
        ['body' => 'Ada Lovelace owns Quiet Hill and can restart Enterprise with us. Your records are safe.', 'restart' => null, 'help.canExtendTrial' => false],
    ],
    'the owner, after a subscription' => [
        fn () => ($this->subscribe)('canceled', ['ends_at' => now()->subDay()]), true,
        ['heading' => 'Your Cloud subscription has ended', 'body' => 'Subscribe to reopen Quiet Hill. Your records are safe, and nothing has been deleted.'],
    ],
    'the owner of a second workspace' => [
        fn () => ($this->state)(['pro_trial_used_at' => null]), true,
        ['heading' => 'Choose a plan for Quiet Hill', 'body' => 'The free trial covers your first workspace only. Subscribe to open Quiet Hill.', 'help.canExtendTrial' => false],
    ],
]);

it('lists the other workspaces on the paused page', function () use ($paused): void {
    Storage::fake('public');
    ($this->state)($paused);
    $other = Workspace::factory()->create(['user_id' => $this->owner->getKey(), 'name' => 'Loud Valley']);
    $other->addMedia(UploadedFile::fake()->image('loud-valley-logo.png'))->toMediaCollection(Workspace::LOGO_MEDIA_COLLECTION);

    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->has('workspaces', 1)
        ->where('workspaces.0.name', 'Loud Valley')
        ->where('workspaces.0.image', fn (string $url): bool => str_contains($url, 'loud-valley-logo'))
        ->where('workspaces.0.url', route('app.home', $other)));
});

it('extends an ended trial once and opens the workspace', function () use ($paused): void {
    ($this->state)([...$paused, 'scheduled_deletion_at' => now()->addDays(14), 'deletion_reason' => DeletionReason::Inactivity]);
    ($this->balance)(300, 0);
    $extend = fn (): TestResponse => $this->postJson("{$this->frame}/billing/trial-extension");

    $extend()->assertExactJson(['url' => url($this->page)]);
    expect($this->workspace->fresh())
        ->onGenericTrial()->toBeTrue()
        ->scheduled_deletion_at->toBeNull()
        ->deletion_reason->toBeNull();

    $opened = $this->get($this->page, ['Sec-Fetch-Dest' => 'document'])->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('Billing/Index')
        ->where('credits.meter.text', '0 of 300 trial credits used')
        ->where('credits.hint', __('cloud::billing.usage.awaiting_payment')));
    expect($opened->inertiaPage()['flash']['waiting'][0])
        ->title->toBe('Pro trial extended')
        ->body->toContain('by 7 days');

    $extend()->assertOk()->assertJsonPath('notice.title', 'This workspace is not eligible for another trial.');

    ($this->state)([...$paused, 'trial_ends_at' => null]);
    $extend()->assertJsonPath('notice.status', 'danger')->assertJsonMissingPath('url');
    expect($this->workspace->fresh()->trial_ends_at)->toBeNull();
});

it('is closed while billing is off', function (): void {
    Feature::define(BillingFeature::class, false);
    Feature::purge(BillingFeature::class);

    $this->get($this->page)->assertForbidden();
    expect($this->postJson("{$this->frame}/billing/portal")->isClientError())->toBeTrue()
        ->and($this->postJson("{$this->frame}/billing/trial")->isClientError())->toBeTrue()
        ->and($this->stripe->requests)->toBe([]);
});

it('keeps billing from a stranger and a guest', function (): void {
    $this->actingAs(User::factory()->withWorkspace()->create());
    $this->get($this->page)->assertNotFound();

    foreach (['billing/portal', 'billing/credits', 'billing/trial', 'billing/trial-extension', 'checkout'] as $address) {
        $this->postJson("{$this->frame}/{$address}", ['pack' => 'small', 'plan' => 'pro', 'interval' => 'yearly'])->assertNotFound();
    }

    $this->deleteJson("{$this->frame}/billing/cancellation")->assertNotFound();
    expect($this->stripe->requests)->toBe([])
        ->and($this->workspace->fresh()->pro_trial_used_at)->toBeNull();

    auth()->logout();
    $this->get($this->page)->assertRedirect(route('app.login'));
});

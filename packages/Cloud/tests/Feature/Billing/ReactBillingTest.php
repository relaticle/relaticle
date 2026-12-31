<?php

declare(strict_types=1);

use App\Enums\Plan;
use App\Features\Billing as BillingFeature;
use App\Models\User;
use App\Models\Workspace;
use Filament\Facades\Filament;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Inertia\Support\Header;
use Inertia\Testing\AssertableInertia;
use Laravel\Cashier\Subscription;
use Laravel\Pennant\Feature;
use Relaticle\Chat\Enums\AiCreditType;
use Relaticle\Chat\Models\AiCreditBalance;
use Relaticle\Chat\Models\AiCreditTransaction;
use Relaticle\Cloud\Billing\Actions\CreateCreditPackCheckout;
use Relaticle\Cloud\Billing\Actions\GrantPurchasedCredits;
use Relaticle\Cloud\Billing\Actions\OpenBillingPortal;
use Relaticle\Cloud\Billing\Data\Renewal;
use Relaticle\Cloud\Billing\Filament\Billing;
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
use Relaticle\Cloud\Billing\Http\ViewModels\BillingViewModel;
use Relaticle\Cloud\Billing\Http\ViewModels\PausedBillingViewModel;
use Relaticle\Cloud\Billing\Jobs\RefreshRenewal;
use Relaticle\Cloud\Billing\Queries\CreditGrantsQuery;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Tests\Helpers\StripeRecorder;

mutates(
    BillingController::class,
    BillingPortalController::class,
    BillingViewModel::class,
    CancellationController::class,
    CreateCreditPackCheckout::class,
    CreditGrantsQuery::class,
    CreditPackCheckoutController::class,
    CreditsCard::class,
    OpenBillingPortal::class,
    PausedBillingController::class,
    PausedBillingViewModel::class,
    PlanCards::class,
    ServePausedBilling::class,
    TrialController::class,
    TrialExtensionController::class,
);

beforeEach(function (): void {
    $this->travelTo('2026-11-13 10:00:00');
    withHostedBilling();
    Queue::fake([RefreshRenewal::class]);
    config()->set('cashier.secret', 'sk_test_fake');
    config()->set('services.stripe.prices', ['pro_monthly' => 'price_pro_monthly', 'pro_yearly' => 'price_pro_yearly', 'scale_monthly' => 'price_scale_monthly', 'scale_yearly' => 'price_scale_yearly']);
    config()->set('services.stripe.products.enterprise', 'prod_enterprise');
    config()->set('services.stripe.credit_packs', ['small' => ['price' => 'price_credits', 'credits' => 1000]]);
    $this->stripe = StripeRecorder::install();

    $this->owner = User::factory()->withWorkspace()->create(['name' => 'Ada Lovelace']);
    $this->workspace = $this->owner->currentWorkspace;
    $this->workspace->forceFill(['name' => 'Quiet Hill', 'stripe_id' => 'cus_fake', 'hosted_free_grandfathered_at' => now()->subYear()])->save();
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $this->actingAs($this->owner);
    $this->page = "/app/{$this->workspace->slug}/billing";
    $this->frame = "/app/{$this->workspace->slug}/frame";

    $this->state = function (array $workspace): void {
        $this->workspace->forceFill(['hosted_free_grandfathered_at' => null, ...$workspace])->save();
    };
    $this->subscribe = function (string $status = 'active', array $more = [], string $type = 'default', string $product = 'prod_pro'): Subscription {
        $subscription = $this->workspace->subscriptions()->create(['type' => $type, 'stripe_id' => "sub_{$type}", 'stripe_status' => $status, 'stripe_price' => 'price_pro_monthly', 'quantity' => 1, ...$more]);
        $subscription->items()->create(['stripe_id' => "si_{$type}", 'stripe_product' => $product, 'stripe_price' => 'price_pro_monthly', 'quantity' => 1]);
        Cache::forever(Renewal::cacheKey("sub_{$type}"), ['renews_at' => now()->addDays(17)->getTimestamp(), 'amount' => 4900, 'amount_due' => null, 'currency' => 'usd', 'card_brand' => 'visa', 'card_last4' => '4242']);

        return $subscription;
    };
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
        ->where('menu', fn (Collection $links): bool => $links->where('isActive', true)->pluck('label')->all() === ['Billing']));
});

it('offers the plans to an owner without a subscription', function (): void {
    ($this->balance)(300, 0);

    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('offer.legacy.title', 'Your Legacy Cloud Free access is protected')
        ->where('offer.canStartTrial', true)
        ->where('offer.trialNotice', null)
        ->where('offer.plans.0.name', 'pro')
        ->where('offer.plans.0.button', 'Upgrade to Cloud Pro')
        ->where('offer.plans.0.yearly.price', '$'.Plan::Pro->yearlyPricePerMonth())
        ->where('offer.plans.0.monthly.price', '$'.Plan::Pro->monthlyPrice())
        ->where('offer.plans.1.name', 'scale')
        ->where('offer.plans.1.badge', 'Recommended')
        ->where('managed', null)
        ->where('packs', [])
        ->where('enterprise.contactUrl', fn (string $url): bool => str_ends_with($url, '/contact?plan=enterprise')));

    ($this->state)(['plan' => Plan::Pro, 'trial_ends_at' => now()->addDays(9), 'pro_trial_used_at' => now()->subDays(5)]);

    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('offer.legacy', null)
        ->where('offer.canStartTrial', false)
        ->where('offer.trialNotice', 'Your card will not be charged until your trial ends on Nov 22, 2026')
        ->where('offer.plans.0.button', 'Subscribe now')
        ->where('credits.hint', __('cloud::billing.usage.awaiting_payment')));
});

it('names the workspace that uses the trial credits of the account', function (): void {
    $other = Workspace::factory()->create(['user_id' => $this->owner->getKey(), 'name' => 'Loud Valley']);
    ($this->state)(['plan' => Plan::Pro, 'trial_ends_at' => now()->addDays(9), 'pro_trial_used_at' => now()->subDays(5)]);
    ($this->balance)(0, 0);
    DB::table('trial_credit_grants')->updateOrInsert(['user_id' => $this->owner->getKey()], ['workspace_id' => $other->getKey()]);

    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('credits.meter', null)
        ->where('credits.hint', null)
        ->where('credits.elsewhere', fn (string $text): bool => str_contains($text, 'already in use on Loud Valley')));
});

it('warns about a payment that failed and a plan that ends', function (string $status, array $more, string $kind, string $title): void {
    ($this->state)(['plan' => Plan::Pro]);
    ($this->subscribe)($status, $more);

    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->has('alerts', 1)
        ->where('alerts.0.kind', $kind)
        ->where('alerts.0.title', $title)
        ->where('offer', null)
        ->where('enterprise', null)
        ->where('summary.canOpenPortal', $kind === 'ending'));
})->with([
    'past due' => ['past_due', [], 'due', 'Payment issue'],
    'canceled' => ['active', ['ends_at' => '2026-11-30 10:00:00'], 'ending', 'Cancellation scheduled'],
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
    ($this->subscribe)('active', ['ends_at' => now()->addDays(17)]);
    $this->actingAs(($this->join)($role));

    $this->postJson("{$this->frame}/billing/portal")->assertForbidden();
    $this->deleteJson("{$this->frame}/billing/cancellation")->assertForbidden();
    $this->postJson("{$this->frame}/checkout", ['plan' => 'pro', 'interval' => 'yearly'])->assertForbidden();

    $this->workspace->subscriptions()->delete();
    ($this->state)(['plan' => Plan::Baseline, 'hosted_free_grandfathered_at' => now()]);
    $this->postJson("{$this->frame}/billing/trial")->assertForbidden();

    ($this->state)(['pro_trial_used_at' => now()->subDays(20)]);
    $this->postJson("{$this->frame}/billing/trial-extension")->assertForbidden();

    ($this->state)(['plan' => Plan::Enterprise]);
    $this->postJson("{$this->frame}/billing/credits", ['pack' => 'small'])->assertForbidden();

    expect($this->stripe->requests)->toBe([])
        ->and($this->workspace->fresh()->trial_ends_at)->toBeNull();
})->with(['admin', 'member', 'viewer']);

it('leads the owner to Stripe', function (): void {
    ($this->state)(['plan' => Plan::Enterprise]);
    config()->set('services.stripe.portal_configurations.managed', 'bpc_managed');

    $this->postJson("{$this->frame}/billing/portal")->assertExactJson(['url' => 'https://billing.stripe.com/p/session/test']);
    $this->postJson("{$this->frame}/billing/credits", ['pack' => 'small'])->assertExactJson(['url' => 'https://checkout.stripe.com/c/pay/cs_test_fake']);

    expect($this->stripe->paramsFor('/billing_portal/sessions')['configuration'])->toBe('bpc_managed');
});

it('says so when Stripe gives no page', function (): void {
    ($this->state)(['plan' => Plan::Pro]);
    $this->stripe->respondTo('/billing_portal/sessions', ['error' => ['type' => 'invalid_request_error', 'message' => 'No such customer']], 400);

    $this->postJson("{$this->frame}/billing/portal")->assertOk()->assertJsonPath('notice.title', __('cloud::billing.errors.checkout_failed'))->assertJsonMissingPath('url');
    $this->postJson("{$this->frame}/billing/credits", ['pack' => 'none'])->assertOk()->assertJsonPath('notice.status', 'danger')->assertJsonMissingPath('url');
});

it('sells no credits before the first payment', function (): void {
    ($this->state)(['plan' => Plan::Pro, 'trial_ends_at' => now()->addDays(9), 'pro_trial_used_at' => now()]);

    $this->postJson("{$this->frame}/billing/credits", ['pack' => 'small'])->assertForbidden();
});

it('starts one trial', function (): void {
    $start = fn (): TestResponse => $this->from($this->page)->post("{$this->frame}/billing/trial");

    $start()->assertRedirect($this->page)->assertInertiaFlash('toast', ['status' => 'success', 'title' => 'Your Pro trial is active. Enjoy!']);
    expect($this->workspace->fresh()->onGenericTrial())->toBeTrue();

    $start()->assertInertiaFlash('toast', ['status' => 'danger', 'title' => 'This workspace is not eligible for another trial.']);
});

it('refuses a trial to a paused workspace', function (): void {
    ($this->state)(['plan' => Plan::Baseline, 'pro_trial_used_at' => null]);

    $this->from($this->page)->post("{$this->frame}/billing/trial")->assertInertiaFlash('toast.status', 'danger');

    expect($this->workspace->fresh()->trial_ends_at)->toBeNull();
});

it('takes a cancellation back and asks at once behind the link of the email', function (): void {
    ($this->state)(['plan' => Plan::Pro]);
    $subscription = ($this->subscribe)('active', ['ends_at' => now()->addDays(17)]);
    $this->stripe->respondTo('/v1/subscriptions/', ['id' => $subscription->stripe_id, 'object' => 'subscription', 'status' => 'active', 'items' => ['object' => 'list', 'data' => []]]);

    $this->get("{$this->page}?action=".Billing::KEEP_SUBSCRIPTION_ACTION)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('ending', ['keepLabel' => 'Keep Cloud Pro', 'heading' => 'Keep Cloud Pro?', 'terms' => 'Cloud Pro renews on Nov 30, 2026 at $49 a month. We charge the card on file then. You can cancel again anytime before.', 'isAsked' => true]));

    $this->from($this->page)->delete("{$this->frame}/billing/cancellation")->assertRedirect($this->page)->assertInertiaFlash('toast', ['status' => 'success', 'title' => 'Cloud Pro renews on Nov 30, 2026']);
    expect($subscription->fresh()->ends_at)->toBeNull();

    $this->from($this->page)->delete("{$this->frame}/billing/cancellation")->assertInertiaFlash('toast.title', __('cloud::billing.keep.failed'));
    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('ending', null));
});

it('waits for a payment until it has arrived', function (): void {
    $this->get("{$this->page}?checkout=success")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('waiting', ['plan' => true, 'credits' => false])
        ->where('enterprise', null));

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

it('asks Stripe for the next charge once, and not for a page read ahead of its click', function (): void {
    ($this->state)(['plan' => Plan::Pro]);
    ($this->subscribe)();
    Cache::forget(Renewal::cacheKey('sub_default'));

    $this->get($this->page, ['Purpose' => 'prefetch'])->assertOk();
    Queue::assertNotPushed(RefreshRenewal::class);

    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('summary.headline', 'Renews automatically'));
    Queue::assertPushedTimes(RefreshRenewal::class, 1);
});

it('gives the page of a paused workspace a document of its own', function () use ($paused): void {
    ($this->state)($paused);

    $this->get($this->page)->assertOk()->assertViewIs('standalone')->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component(PausedBillingController::PAGE)
        ->where('heading', 'Your Pro trial has ended')
        ->where('body', 'Subscribe to reopen Quiet Hill. Your records are safe for now. If no one signs in for 60 days, we delete the workspace.')
        ->where('isActivating', false)
        ->where('offer.plans.0.name', 'pro')
        ->where('help.canExtendTrial', true)
        ->where('restart', null)
        ->missing('frame'));

    // Inside the app the page was asked for by a script that does not hold it.
    $visit = [Header::INERTIA => 'true', Header::VERSION => inertia()->getVersion()];
    $this->get($this->page, $visit)->assertConflict()->assertHeader(Header::LOCATION, url($this->page));
    $this->get($this->page, [...$visit, Header::PARTIAL_COMPONENT => PausedBillingController::PAGE, Header::PARTIAL_ONLY => 'isActivating'])->assertOk()->assertJsonPath('props.isActivating', false);
});

it('leads from the paused page to the workspace once it is open', function (): void {
    $home = Filament::getUrl($this->workspace);
    $this->get("{$this->page}?checkout=reopened")->assertRedirect($home);

    $this->get("{$this->page}?checkout=reopened", [Header::INERTIA => 'true', Header::VERSION => inertia()->getVersion(), Header::PARTIAL_COMPONENT => PausedBillingController::PAGE, Header::PARTIAL_ONLY => 'isActivating'])
        ->assertConflict()
        ->assertHeader(Header::LOCATION, $home);
});

it('waits on the paused page for the payment that opens the workspace', function () use ($paused): void {
    ($this->state)($paused);

    $this->get("{$this->page}?checkout=reopened")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->component(PausedBillingController::PAGE)->where('isActivating', true));
});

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
    'the owner, after the plan we gave ended' => [
        fn () => ($this->subscribe)('canceled', ['ends_at' => now()->subDay()], 'managed', 'prod_enterprise'), true,
        ['heading' => 'Your Enterprise plan has ended', 'body' => 'Talk to us to restart Enterprise for Quiet Hill. Your records are safe, and nothing has been deleted.', 'restart.label' => 'Restart Enterprise', 'help' => null],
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
    ($this->state)($paused);
    $other = Workspace::factory()->create(['user_id' => $this->owner->getKey(), 'name' => 'Loud Valley']);

    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->has('workspaces', 1)
        ->where('workspaces.0.name', 'Loud Valley')
        ->where('workspaces.0.url', Filament::getUrl($other)));
});

it('extends an ended trial once and opens the workspace', function () use ($paused): void {
    ($this->state)($paused);

    $this->postJson("{$this->frame}/billing/trial-extension")->assertExactJson(['url' => url($this->page)]);
    expect($this->workspace->fresh()->onGenericTrial())->toBeTrue();
    expect($this->get($this->page, ['Sec-Fetch-Dest' => 'document'])->inertiaPage()['flash']['waiting'][0]['title'])->toBe('Pro trial extended');

    $this->postJson("{$this->frame}/billing/trial-extension")->assertOk()->assertJsonPath('notice.title', 'This workspace is not eligible for another trial.');
});

it('is closed while billing is off', function (): void {
    Feature::define(BillingFeature::class, false);
    Feature::purge(BillingFeature::class);

    $this->get($this->page)->assertForbidden();
    expect($this->postJson("{$this->frame}/billing/portal")->isClientError())->toBeTrue()
        ->and($this->postJson("{$this->frame}/billing/trial")->isClientError())->toBeTrue()
        ->and($this->stripe->requests)->toBe([]);
});

it('keeps the old billing page and closes the new addresses without the flag', function () use ($paused): void {
    config()->set('relaticle.features.react_pages', []);

    $this->get($this->page)->assertOk()->assertSeeLivewire(Billing::class);
    $this->postJson("{$this->frame}/billing/portal")->assertNotFound();

    ($this->state)($paused);
    $this->get($this->page)->assertOk()->assertSeeLivewire(Billing::class);
});

it('keeps billing from a stranger and a guest', function (): void {
    $this->actingAs(User::factory()->withWorkspace()->create());
    $this->get($this->page)->assertNotFound();
    $this->postJson("{$this->frame}/billing/portal")->assertNotFound();

    auth()->logout();
    $this->get($this->page)->assertRedirect(Filament::getLoginUrl());
});

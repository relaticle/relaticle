<?php

declare(strict_types=1);

use App\Enums\Plan;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Laravel\Cashier\Subscription;
use Relaticle\Chat\Models\AiCreditBalance;
use Relaticle\Cloud\Billing\Actions\GrantPurchasedCredits;
use Relaticle\Cloud\Billing\Data\Renewal;
use Relaticle\Cloud\Billing\Http\Controllers\BillingController;
use Relaticle\Cloud\Billing\Http\Controllers\PausedBillingController;
use Relaticle\Cloud\Billing\Jobs\RefreshRenewal;
use Tests\Helpers\StripeRecorder;

mutates(BillingController::class, PausedBillingController::class);
pest()->group('webkit');

beforeEach(function (): void {
    withHostedBilling();
    $this->withVite();
    Queue::fake([RefreshRenewal::class]);
    config()->set('cashier.secret', 'sk_test_fake');
    config()->set('services.stripe.prices', ['pro_monthly' => 'price_pro_monthly', 'pro_yearly' => 'price_pro_yearly', 'scale_monthly' => 'price_scale_monthly', 'scale_yearly' => 'price_scale_yearly']);
    config()->set('services.stripe.credit_packs', ['small' => ['price' => 'price_credits', 'credits' => 1000]]);
    $this->stripe = StripeRecorder::install();

    $this->user = User::factory()->withWorkspace()->create(['name' => 'Ada Lovelace']);
    $this->workspace = $this->user->currentWorkspace;
    $this->workspace->forceFill(['name' => 'Quiet Hill', 'slug' => 'quiet-hill', 'stripe_id' => 'cus_fake'])->save();
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);

    $this->subscribe = function (array $more = []): Subscription {
        $subscription = $this->workspace->subscriptions()->create(['type' => 'default', 'stripe_id' => 'sub_fake', 'stripe_status' => 'active', 'stripe_price' => 'price_pro_monthly', 'quantity' => 1, ...$more]);
        $subscription->items()->create(['stripe_id' => 'si_fake', 'stripe_product' => 'prod_pro', 'stripe_price' => 'price_pro_monthly', 'quantity' => 1]);
        Cache::forever(Renewal::cacheKey('sub_fake'), ['renews_at' => now()->addDays(17)->getTimestamp(), 'amount' => 4900, 'amount_due' => null, 'currency' => 'usd', 'card_brand' => 'visa', 'card_last4' => '4242']);
        $this->workspace->forceFill(['plan' => Plan::Pro])->save();

        return $subscription;
    };
});

afterEach(fn () => StripeRecorder::uninstall());

it('compares the prices and starts the trial', function (): void {
    $this->workspace->forceFill(['plan' => Plan::Baseline, 'trial_ends_at' => null, 'pro_trial_used_at' => null, 'hosted_free_grandfathered_at' => now()->subYear()])->save();

    visitAs($this->user, '/app/quiet-hill/billing', 1440, 900)
        ->assertSee('$'.Plan::Pro->yearlyPricePerMonth())
        ->click('label:has-text("Monthly")')
        ->assertSee('$'.Plan::Pro->monthlyPrice())
        ->click(byRole('button', 'Start 14-day Pro trial'))
        ->assertSee('Your Pro trial is active. Enjoy!')
        ->assertDontSee('Start 14-day Pro trial')
        ->assertNoJavaScriptErrors();

    expect($this->workspace->refresh()->onGenericTrial())->toBeTrue();
});

it('asks at once behind the link of the email and keeps the plan', function (): void {
    $subscription = ($this->subscribe)(['ends_at' => now()->addDays(17)]);
    $this->stripe->respondTo('/v1/subscriptions/', ['id' => 'sub_fake', 'object' => 'subscription', 'status' => 'active', 'items' => ['object' => 'list', 'data' => []]]);

    visitAs($this->user, '/app/quiet-hill/billing?action=keepSubscription', 393, 852)
        ->assertSeeIn('[role=alertdialog]', 'Keep Cloud Pro?')
        ->assertScript('location.search', '')
        ->click(inRole('alertdialog', 'Keep Cloud Pro?', byRole('button', 'Keep Cloud Pro')))
        ->assertMissing('[role=alertdialog]')
        ->assertDontSee('Cancellation scheduled')
        ->assertScript('document.documentElement.scrollWidth', 393)
        ->assertNoJavaScriptErrors();

    expect($subscription->fresh()->ends_at)->toBeNull();
});

it('buys credits and waits until they have arrived', function (): void {
    $this->workspace->forceFill(['plan' => Plan::Enterprise])->save();
    AiCreditBalance::query()->updateOrCreate(['workspace_id' => $this->workspace->getKey()], ['credits_remaining' => 10, 'credits_used' => 90, 'purchased_credits' => 0, 'period_starts_at' => now()->startOfMonth(), 'period_ends_at' => now()->addDays(17)]);
    $page = visitAs($this->user, '/app/quiet-hill/billing', 1440, 900);
    $this->stripe->respondTo('/checkout/sessions', ['id' => 'cs_test_1', 'object' => 'checkout.session', 'url' => url('/app/quiet-hill/billing?credits=cs_test_1')]);

    $page->click(byRole('button', 'Buy more credits'))
        ->click(byRole('menuitem', 'Buy 1,000 credits'))
        ->assertSee(__('cloud::billing.packs.fulfilling_title'));

    resolve(GrantPurchasedCredits::class)->execute($this->workspace, 'price_credits', 'cs_test_1');

    $page->assertDontSee(__('cloud::billing.packs.fulfilling_title'))->assertSee('1,010')->assertNoJavaScriptErrors();
});

it('opens a paused workspace again after the payment, on a phone', function (): void {
    $this->workspace->forceFill(['plan' => Plan::Baseline, 'trial_ends_at' => null, 'pro_trial_used_at' => now()->subDays(20), 'paused_at' => now()->subDay(), 'hosted_free_grandfathered_at' => null])->save();
    $page = visitAs($this->user, '/app/quiet-hill/billing', 393, 852);
    $this->stripe->respondTo('/checkout/sessions', ['id' => 'cs_test_1', 'object' => 'checkout.session', 'url' => url('/app/quiet-hill/billing?checkout=reopened')]);

    $page->assertSee('Your Pro trial has ended')
        ->assertNoAccessibilityIssues(3)
        ->assertScript('document.documentElement.scrollWidth', 393)
        ->click(byRole('button', 'Choose a plan'))
        ->assertVisible('[role=dialog]')
        ->click('button:has-text("Proceed to payment")')
        ->assertSee(__('cloud::billing.upgrade.activating'));

    ($this->subscribe)();

    $page->assertPathIs('/app/quiet-hill')->assertNoJavaScriptErrors();
});

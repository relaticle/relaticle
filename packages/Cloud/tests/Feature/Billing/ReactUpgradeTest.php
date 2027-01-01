<?php

declare(strict_types=1);

use App\Enums\Plan;
use App\Features\Billing as BillingFeature;
use App\Models\User;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Testing\TestResponse;
use Laravel\Pennant\Feature;
use Relaticle\Cloud\Billing\Http\Controllers\SubscriptionCheckoutController;
use Relaticle\Cloud\Billing\Http\Support\PaymentPage;
use Relaticle\Cloud\Billing\UpgradeOffers;
use Stripe\Exception\InvalidRequestException;
use Tests\Helpers\StripeRecorder;

mutates(PaymentPage::class, SubscriptionCheckoutController::class, UpgradeOffers::class);

beforeEach(function (): void {
    $this->travelTo('2026-11-13 10:00:00');
    withHostedBilling();
    config()->set('cashier.secret', 'sk_test_fake');
    config()->set('services.stripe.prices', ['pro_monthly' => 'price_pro_monthly', 'pro_yearly' => 'price_pro_yearly', 'scale_monthly' => 'price_scale_monthly', 'scale_yearly' => 'price_scale_yearly']);
    $this->stripe = StripeRecorder::install();

    $this->owner = User::factory()->withWorkspace()->create();
    $this->workspace = $this->owner->currentWorkspace;
    $this->workspace->forceFill(['name' => 'Quiet Hill', 'plan' => Plan::Baseline, 'stripe_id' => 'cus_fake', 'hosted_free_grandfathered_at' => now()->subYear()])->save();
    $this->actingAs($this->owner);

    $this->offer = fn (): ?array => $this->get(route('app.companies.index', $this->workspace))->assertOk()->inertiaProps('frame.upgrade');
    $this->checkout = fn (string $plan = 'pro', string $interval = 'yearly'): TestResponse => $this->postJson(route('app.checkout', $this->workspace), ['plan' => $plan, 'interval' => $interval]);
});

afterEach(fn () => StripeRecorder::uninstall());

$notForSale = [
    'the free plan' => ['baseline', 'yearly'],
    'the old name of the free plan' => ['free', 'yearly'],
    'a plan we agree with the customer' => ['enterprise', 'yearly'],
    'a plan that does not exist' => ['platinum', 'yearly'],
    'a period that does not exist' => ['pro', 'weekly'],
];

it('sends the owner to Stripe for the price of the plan and the period', function (string $plan, string $interval): void {
    ($this->checkout)($plan, $interval)->assertExactJson(['url' => 'https://checkout.stripe.com/c/pay/cs_test_fake']);

    expect($this->stripe->paramsFor('/checkout/sessions')['line_items'][0]['price'])->toBe("price_{$plan}_{$interval}");
})->with(['pro', 'scale'])->with(['monthly', 'yearly']);

it('lets the owner of a paused workspace pay to open it again', function (): void {
    $this->workspace->forceFill(['hosted_free_grandfathered_at' => null, 'pro_trial_used_at' => now()->subDays(20)])->save();

    ($this->checkout)()->assertExactJson(['url' => 'https://checkout.stripe.com/c/pay/cs_test_fake']);

    expect($this->stripe->paramsFor('/checkout/sessions')['success_url'])->toBe(route('app.billing', $this->workspace).'?checkout=reopened');
});

it('shows the plans with what they cost on any page', function (): void {
    $offer = ($this->offer)();

    expect($offer['url'])->toBe(route('app.checkout', $this->workspace))
        ->and($offer['trialNotice'])->toBeNull()
        ->and($offer['plans'])->toHaveCount(2)
        ->and($offer['plans'][0])->toMatchArray([
            'name' => 'pro',
            'label' => 'Cloud Pro',
            'lineItem' => 'Cloud Pro for Quiet Hill',
            'credits' => number_format(Plan::Pro->credits()).' AI credits / month',
            'yearly' => ['rate' => '$'.Plan::Pro->yearlyPricePerMonth().' / month', 'amount' => '$'.number_format(Plan::Pro->yearlyPrice())],
            'monthly' => ['rate' => '$'.Plan::Pro->monthlyPrice().' / month', 'amount' => '$'.number_format(Plan::Pro->monthlyPrice())],
        ])
        ->and($offer['plans'][1])->toMatchArray([
            'name' => 'scale',
            'label' => 'Cloud Scale',
            'lineItem' => 'Cloud Scale for Quiet Hill',
            'credits' => number_format(Plan::Scale->credits()).' AI credits / month',
            'yearly' => ['rate' => '$'.Plan::Scale->yearlyPricePerMonth().' / month', 'amount' => '$'.number_format(Plan::Scale->yearlyPrice())],
            'monthly' => ['rate' => '$'.Plan::Scale->monthlyPrice().' / month', 'amount' => '$'.number_format(Plan::Scale->monthlyPrice())],
        ]);
});

it('tells a workspace on a trial when the card is charged first', function (): void {
    $this->workspace->forceFill(['trial_ends_at' => now()->addDays(9)])->save();

    expect(($this->offer)()['trialNotice'])->toBe('Your card will not be charged until your trial ends on Nov 22, 2026');
});

it('offers and opens no checkout for who may not buy a plan', function (Closure $arrange): void {
    $arrange->call($this);

    expect(($this->offer)())->toBeNull();
    ($this->checkout)()->assertForbidden();
    expect($this->stripe->requests)->toBe([]);
})->with([
    'an admin' => [function (): void {
        $admin = User::factory()->create();
        $this->workspace->users()->attach($admin, ['role' => 'admin']);
        $this->actingAs($admin);
    }],
    'a workspace that subscribes' => [fn () => $this->workspace->subscriptions()->create(['type' => 'default', 'stripe_id' => 'sub_fake', 'stripe_status' => 'active', 'stripe_price' => 'price_pro_yearly', 'quantity' => 1])],
    'a workspace on Enterprise' => [fn () => $this->workspace->forceFill(['plan' => Plan::Enterprise])->save()],
    'an installation without billing' => [function (): void {
        Feature::define(BillingFeature::class, false);
        Feature::purge(BillingFeature::class);
    }],
]);

it('says so and reports nothing when the plan or the period is not for sale', function (string $plan, string $interval): void {
    Exceptions::fake();

    ($this->checkout)($plan, $interval)
        ->assertOk()
        ->assertJsonPath('notice.status', 'danger')
        ->assertJsonPath('notice.title', __('cloud::billing.errors.checkout_failed'))
        ->assertJsonMissingPath('url');

    expect($this->stripe->requests)->toBe([]);
    Exceptions::assertNothingReported();
})->with($notForSale);

it('says so and reports it when checkout fails on our side', function (Closure $arrange, string $exception): void {
    Exceptions::fake();
    $arrange->call($this);

    ($this->checkout)()
        ->assertOk()
        ->assertJsonPath('notice.status', 'danger')
        ->assertJsonPath('notice.title', __('cloud::billing.errors.checkout_failed'))
        ->assertJsonMissingPath('url');

    Exceptions::assertReported($exception);
})->with([
    'Stripe refuses' => [fn () => $this->stripe->respondTo('/checkout/sessions', ['error' => ['type' => 'invalid_request_error', 'message' => 'Checkout unavailable']], 400), InvalidRequestException::class],
    'no price is set' => [fn () => config()->set('services.stripe.prices.pro_yearly', null), InvalidArgumentException::class],
]);

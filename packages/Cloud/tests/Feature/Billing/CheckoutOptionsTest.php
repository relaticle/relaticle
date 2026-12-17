<?php

declare(strict_types=1);

use App\Enums\Plan;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider;
use Illuminate\Foundation\Testing\CachedState;
use Illuminate\Support\Facades\DB;
use Relaticle\Cloud\Billing\Actions\CreateCreditPackCheckout;
use Relaticle\Cloud\Billing\Actions\CreateSubscriptionCheckout;
use Relaticle\Cloud\Billing\Mail\ProTrialEndingSoonMail;

mutates(CreateSubscriptionCheckout::class);

beforeEach(function (): void {
    config()->set('services.stripe.prices.pro_monthly', 'price_pro_monthly_test');
    config()->set('services.stripe.prices.pro_yearly', 'price_pro_yearly_test');
    config()->set('services.stripe.prices.scale_monthly', 'price_scale_monthly_test');
    config()->set('services.stripe.prices.scale_yearly', 'price_scale_yearly_test');
});

function checkoutWorkspace(): Workspace
{
    /** @var Workspace $workspace */
    $workspace = User::factory()->withPersonalWorkspace()->create()->currentWorkspace;

    return $workspace;
}

/**
 * The checkout action exposes only execute() publicly (single-execute convention);
 * its price/option helpers are private, so we reach them via reflection to assert
 * the option-building logic without making a real Stripe call.
 *
 * @param  array<int, mixed>  $args
 */
function invokeCheckout(string $method, array $args): mixed
{
    return (new ReflectionMethod(CreateSubscriptionCheckout::class, $method))
        ->invoke(app(CreateSubscriptionCheckout::class), ...$args);
}

it('builds monthly checkout options with managed payments enabled', function (): void {
    config()->set('services.stripe.managed_payments', true);

    expect(invokeCheckout('priceId', [Plan::Pro, 'monthly']))->toBe('price_pro_monthly_test')
        ->and(invokeCheckout('sessionOptions', [checkoutWorkspace(), false]))->toHaveKey('managed_payments.enabled', true);
});

it('rejects an interval that is not a configured billing period', function (): void {
    expect(fn (): mixed => invokeCheckout('priceId', [Plan::Pro, 'weekly']))
        ->toThrow(InvalidArgumentException::class);
});

it('omits managed payments when the switch is off', function (): void {
    config()->set('services.stripe.managed_payments', false);

    $options = invokeCheckout('sessionOptions', [checkoutWorkspace(), false]);

    expect($options)->not->toHaveKey('managed_payments');
});

it('selects the yearly price for the yearly interval', function (): void {
    expect(invokeCheckout('priceId', [Plan::Pro, 'yearly']))->toBe('price_pro_yearly_test');
});

it('selects the Scale price for the Scale plan', function (): void {
    expect(invokeCheckout('priceId', [Plan::Scale, 'monthly']))->toBe('price_scale_monthly_test')
        ->and(invokeCheckout('priceId', [Plan::Scale, 'yearly']))->toBe('price_scale_yearly_test');
});

it('rejects a plan that is not sold through checkout', function (Plan $plan): void {
    expect(fn (): mixed => invokeCheckout('priceId', [$plan, 'yearly']))
        ->toThrow(InvalidArgumentException::class);
})->with([Plan::Baseline, Plan::Enterprise]);

it('points success and cancel urls at the workspace billing page', function (): void {
    $workspace = checkoutWorkspace();

    $options = invokeCheckout('sessionOptions', [$workspace, false]);

    expect($options['success_url'])->toContain("/app/{$workspace->slug}/billing")
        ->and($options['success_url'])->toContain('checkout=success')
        ->and($options['cancel_url'])->toContain("/app/{$workspace->slug}/billing");
});

/** @param array<int, mixed> $args */
function invokePackCheckout(string $method, array $args): mixed
{
    return (new ReflectionMethod(CreateCreditPackCheckout::class, $method))
        ->invoke(app(CreateCreditPackCheckout::class), ...$args);
}

it('builds pack checkout options with metadata and managed payments', function (): void {
    config()->set('services.stripe.managed_payments', true);
    config()->set('services.stripe.credit_packs.small.price', 'price_credits_1k_test');

    $workspace = checkoutWorkspace();
    $options = invokePackCheckout('sessionOptions', [$workspace, 'price_credits_1k_test']);

    expect($options)->toHaveKey('managed_payments.enabled', true)
        ->and($options['metadata']['team_id'])->toBe((string) $workspace->getKey())
        ->and($options['metadata']['credit_pack_price'])->toBe('price_credits_1k_test')
        ->and($options['success_url'])->toEndWith('?credits={CHECKOUT_SESSION_ID}');
});

it('rejects an unknown pack key', function (): void {
    expect(fn (): mixed => invokePackCheckout('priceId', ['mega']))
        ->toThrow(InvalidArgumentException::class);
});

it('rejects a pack whose price is not configured', function (): void {
    config()->set('services.stripe.credit_packs.small.price', null);

    expect(fn (): mixed => invokePackCheckout('priceId', ['small']))
        ->toThrow(InvalidArgumentException::class);
});

function unsavedWorkspace(): Workspace
{
    return new Workspace(['slug' => 'acme', 'name' => 'Acme']);
}

/**
 * A subdomain-routed app panel (APP_PANEL_DOMAIN, as production runs) serves the
 * billing page at {domain}/{slug}/billing. There is no "/app" path prefix. Any
 * URL handed to Stripe has to follow the registered route, otherwise returning
 * from Checkout lands on a 404.
 */
describe('domain-routed app panel', function (): void {
    beforeEach(function (): void {
        $connection = config('database.default');
        $database = config("database.connections.{$connection}.database");

        putenv('APP_PANEL_DOMAIN=app.example.com');
        CachedState::$cachedRoutes = null;
        CachedState::$cachedConfig = null;
        RouteServiceProvider::loadCachedRoutesUsing(null);
        LoadConfiguration::alwaysUse(null);
        $this->refreshApplication();

        config(["database.connections.{$connection}.database" => $database]);
        DB::purge($connection);
        $this->beginDatabaseTransaction();

        config()->set('services.stripe.prices.pro_monthly', 'price_pro_monthly_test');
        config()->set('services.stripe.credit_packs.small.price', 'price_credits_1k_test');
    });

    afterEach(function (): void {
        putenv('APP_PANEL_DOMAIN');
        CachedState::$cachedRoutes = null;
        CachedState::$cachedConfig = null;
    });

    it('returns from pro checkout to the billing route without a panel path prefix', function (): void {
        $options = invokeCheckout('sessionOptions', [unsavedWorkspace(), false]);

        expect($options['cancel_url'])->toBe('http://app.example.com/acme/billing')
            ->and($options['success_url'])->toBe('http://app.example.com/acme/billing?checkout=success');
    });

    it('returns from credit pack checkout to the billing route without a panel path prefix', function (): void {
        $options = invokePackCheckout('sessionOptions', [unsavedWorkspace(), 'price_credits_1k_test']);

        expect($options['cancel_url'])->toBe('http://app.example.com/acme/billing')
            ->and($options['success_url'])->toBe('http://app.example.com/acme/billing?credits={CHECKOUT_SESSION_ID}');
    });

    it('links the trial reminder email at the billing route without a panel path prefix', function (): void {
        expect((string) (new ProTrialEndingSoonMail(unsavedWorkspace(), now()->addDays(3)))->render())
            ->toContain('http://app.example.com/acme/billing')
            ->not->toContain('/app/acme/billing');
    });
});

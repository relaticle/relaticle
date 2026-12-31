<?php

declare(strict_types=1);

use App\Enums\BillingStatus;
use App\Enums\DeletionReason;
use App\Enums\Plan;
use App\Features\Billing as BillingFeature;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use App\Support\Locales;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Cashier\Subscription;
use Laravel\Pennant\Feature;
use Relaticle\Chat\Enums\AiCreditType;
use Relaticle\Chat\Models\AiCreditBalance;
use Relaticle\Chat\Models\AiCreditTransaction;
use Relaticle\Chat\Services\CreditService;
use Relaticle\Cloud\Billing\Actions\ExtendEndedTrial;
use Relaticle\Cloud\Billing\Actions\GrantPurchasedCredits;
use Relaticle\Cloud\Billing\Actions\StartProTrial;
use Relaticle\Cloud\Billing\CreditPackCatalog;
use Relaticle\Cloud\Billing\Data\BillingSummary;
use Relaticle\Cloud\Billing\Data\Renewal;
use Relaticle\Cloud\Billing\Filament\Billing;
use Relaticle\Cloud\Billing\Jobs\RefreshRenewal;
use Relaticle\Cloud\Entitlements\PlanEntitlements;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Tests\Helpers\StripeRecorder;

mutates(
    Billing::class,
    CreditPackCatalog::class,
    ExtendEndedTrial::class,
    PlanEntitlements::class,
    StartProTrial::class,
);

beforeEach(function (): void {
    Queue::fake([RefreshRenewal::class]);
    config()->set('services.stripe.prices.pro_monthly', 'price_pro_monthly_test');
    config()->set('services.stripe.prices.pro_yearly', 'price_pro_yearly_test');
});

/** @return array{0: User, 1: Workspace} */
function billingPageOwner(): array
{
    $user = User::factory()->withPersonalWorkspace()->create();

    /** @var Workspace $workspace */
    $workspace = $user->currentWorkspace;
    $workspace->forceFill(['hosted_free_grandfathered_at' => now()])->save();

    test()->actingAs($user);

    return [$user, $workspace];
}

it('is forbidden when the billing feature is off', function (): void {
    Feature::define(BillingFeature::class, false);
    billingPageOwner();

    livewire(Billing::class)->assertForbidden();
});

it('shows trial CTA to an owner who never trialed', function (): void {
    withHostedBilling();

    billingPageOwner();

    livewire(Billing::class)
        ->assertSee(__('billing.plans.legacy_free'))
        ->assertSee(__('cloud::billing.legacy_free.title', ['plan' => __('billing.plans.legacy_free')]))
        ->assertDontSee(':plan')
        ->assertDontSee(Plan::Baseline->name)
        ->assertSee(__('cloud::billing.trial.start_button'));
});

it('hides the trial CTA once the workspace used its trial', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    $workspace->forceFill(['pro_trial_used_at' => now()])->save();

    livewire(Billing::class)
        ->assertDontSee(__('cloud::billing.trial.start_button'))
        ->assertSee(__('cloud::billing.upgrade.button', ['plan' => 'Cloud Pro']))
        ->assertDontSee('@js(', false);
});

it('asks a paused workspace that never trialed to subscribe, without offering a trial', function (): void {
    withHostedBilling();

    config()->set('services.stripe.credit_packs.small', ['price' => 'price_credits_1k_test', 'credits' => 1000]);
    [, $workspace] = billingPageOwner();
    $workspace->forceFill(['hosted_free_grandfathered_at' => null])->save();

    livewire(Billing::class)
        ->assertSee(__('cloud::billing.paused.heading.no_subscription', ['workspace' => $workspace->name]))
        ->assertDontSee('cloud::billing.paused.heading.', false)
        ->assertSee(__('cloud::billing.paused.owner_body_free', ['workspace' => $workspace->name]))
        ->assertDontSee(__('cloud::billing.paused.owner_body', ['workspace' => $workspace->name]))
        ->assertSee(__('cloud::billing.paused.continue'))
        ->assertDontSee(__('cloud::billing.trial.start_button'))
        ->assertDontSee(__('cloud::billing.upgrade.button', ['plan' => 'Cloud Pro']))
        ->assertDontSee(__('cloud::billing.packs.buy', ['credits' => number_format(1000)]));
});

it('refuses to start a trial on a paused workspace', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    $workspace->forceFill(['hosted_free_grandfathered_at' => null])->save();

    livewire(Billing::class)
        ->call('startTrial')
        ->assertNotified(__('cloud::billing.trial.not_available'))
        ->assertNoRedirect();

    expect($workspace->refresh()->pro_trial_used_at)->toBeNull();
});

it('tells a paused workspace with a mailbox that its sync is paused too', function (): void {
    withHostedBilling();

    [$user, $workspace] = billingPageOwner();
    $workspace->forceFill(['hosted_free_grandfathered_at' => null, 'pro_trial_used_at' => now()->subDays(15)])->save();

    $this->get(Billing::getUrl(panel: 'app', tenant: $workspace))
        ->assertOk()
        ->assertDontSee(__('cloud::billing.paused.mailbox_sync'));

    ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
    ]));

    $this->get(Billing::getUrl(panel: 'app', tenant: $workspace))
        ->assertOk()
        ->assertSee(__('cloud::billing.paused.mailbox_sync'));
});

it('replaces the app shell with a standalone paused screen when the trial ends', function (): void {
    withHostedBilling();

    config()->set('app.url', 'https://marketing.test');
    [, $workspace] = billingPageOwner();
    $workspace->forceFill([
        'hosted_free_grandfathered_at' => null,
        'plan' => Plan::Pro,
        'pro_trial_used_at' => now()->subDays(14),
        'trial_ends_at' => now()->subHour(),
    ])->save();

    $this->get(Billing::getUrl(panel: 'app', tenant: $workspace))
        ->assertOk()
        ->assertSee(__('cloud::billing.paused.heading.trial_ended'))
        ->assertDontSee('cloud::billing.paused.heading.', false)
        ->assertSee(__('cloud::billing.paused.owner_body', ['workspace' => $workspace->name]))
        ->assertSee(__('cloud::billing.paused.continue'))
        ->assertSee('href="https://marketing.test/contact"', false)
        ->assertSee(__('cloud::billing.paused.sign_out'))
        ->assertDontSee('Delete workspace')
        ->assertDontSee('fi-sidebar', false)
        ->assertDontSee(__('cloud::billing.usage.available_label'));
});

it('opens the upgrade modal from the paused screen instead of a review page', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    $workspace->forceFill(['hosted_free_grandfathered_at' => null, 'pro_trial_used_at' => now()->subDays(20)])->save();

    livewire(Billing::class)
        ->assertSee(__('cloud::billing.paused.continue'))
        ->assertSeeHtml("open-modal', { id: 'upgrade-plan' }")
        ->assertDontSee(__('cloud::billing.upgrade.review.proceed'))
        ->assertDontSee('Js::from', false);
});

it('opens the dashboard when a reopening checkout returns after the subscription landed', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();

    livewire(Billing::class, ['checkout' => Billing::CHECKOUT_REOPENED])
        ->assertRedirect(route('app.home', $workspace));
});

it('keeps an ordinary upgrade on the billing page when checkout returns', function (): void {
    withHostedBilling();

    billingPageOwner();

    livewire(Billing::class, ['checkout' => Billing::CHECKOUT_SUCCESS])
        ->assertNoRedirect();
});

it('waits on the paused screen while a reopening checkout is still activating', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    $workspace->forceFill(['hosted_free_grandfathered_at' => null, 'pro_trial_used_at' => now()->subDays(20)])->save();

    livewire(Billing::class, ['checkout' => Billing::CHECKOUT_REOPENED])
        ->assertNoRedirect()
        ->assertSee(__('cloud::billing.upgrade.activating'));
});

it('names the ended subscription on the paused screen', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    $workspace->forceFill(['hosted_free_grandfathered_at' => null, 'pro_trial_used_at' => now()->subMonths(2)])->save();
    $workspace->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_ended',
        'stripe_status' => 'canceled',
        'stripe_price' => 'price_pro_monthly_test',
        'quantity' => 1,
        'ends_at' => now()->subDay(),
    ]);

    livewire(Billing::class)
        ->assertSee(__('cloud::billing.paused.heading.subscription_ended'))
        ->assertSee(__('cloud::billing.paused.owner_body', ['workspace' => $workspace->name]))
        ->assertDontSee(__('cloud::billing.paused.owner_body_trial', ['workspace' => $workspace->name]))
        ->assertDontSee('cloud::billing.paused.heading.', false)
        ->assertDontSee(__('cloud::billing.paused.heading.trial_ended'));
});

it('names the lapsed managed plan on the paused screen and offers to restart it first', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    $workspace->forceFill(['hosted_free_grandfathered_at' => null])->save();
    endedSubscriptionOn($workspace, 'managed', 'sub_ended_enterprise', product: 'prod_enterprise_test');

    livewire(Billing::class)
        ->assertSee(__('cloud::billing.paused.heading.managed_ended', ['plan' => 'Enterprise']))
        ->assertSee(__('cloud::billing.paused.owner_body_managed', ['plan' => 'Enterprise', 'workspace' => $workspace->name]))
        ->assertSee(__('cloud::billing.paused.restart_managed', ['plan' => 'Enterprise']))
        ->assertSee('/contact?plan=enterprise', false)
        ->assertSee(__('cloud::billing.paused.continue'))
        ->assertDontSee(__('cloud::billing.paused.heading.subscription_ended'))
        ->assertDontSee(__('cloud::billing.paused.owner_body', ['workspace' => $workspace->name]));
});

it('names Cloud Pro when Pro ended after an older managed plan', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    $workspace->forceFill(['hosted_free_grandfathered_at' => null])->save();
    endedSubscriptionOn($workspace, 'managed', 'sub_ended_enterprise', product: 'prod_enterprise_test', endedAt: now()->subMonth());
    endedSubscriptionOn($workspace, 'default', 'sub_ended_pro', product: 'prod_pro_test');

    livewire(Billing::class)
        ->assertSee(__('cloud::billing.paused.heading.subscription_ended'))
        ->assertDontSee(__('cloud::billing.paused.heading.managed_ended', ['plan' => 'Enterprise']));
});

it('tells a member of a lapsed managed workspace that the owner restarts the plan with us', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    $workspace->forceFill(['hosted_free_grandfathered_at' => null])->save();
    endedSubscriptionOn($workspace, 'managed', 'sub_ended_enterprise', product: 'prod_enterprise_test');
    $member = User::factory()->create();
    $workspace->users()->attach($member, ['role' => 'member']);

    test()->actingAs($member);
    resolve(CurrentWorkspace::class)->set($workspace->refresh());

    livewire(Billing::class)
        ->assertSee(__('cloud::billing.paused.member_body_managed', ['owner' => $workspace->owner->name, 'workspace' => $workspace->name, 'plan' => 'Enterprise']))
        ->assertDontSee(__('cloud::billing.paused.restart_managed', ['plan' => 'Enterprise']));
});

function endedSubscriptionOn(Workspace $workspace, string $type, string $stripeId, string $product, ?CarbonImmutable $endedAt = null): void
{
    config()->set('services.stripe.products.enterprise', 'prod_enterprise_test');

    $workspace->subscriptions()->create([
        'type' => $type,
        'stripe_id' => $stripeId,
        'stripe_status' => 'canceled',
        'stripe_price' => $type === 'default' ? 'price_pro_monthly_test' : "price_inline_{$stripeId}",
        'quantity' => 1,
        'ends_at' => $endedAt ?? now()->subDay(),
    ])->items()->create([
        'stripe_id' => "si_{$stripeId}",
        'stripe_product' => $product,
        'stripe_price' => $type === 'default' ? 'price_pro_monthly_test' : "price_inline_{$stripeId}",
        'quantity' => 1,
    ]);
}

it('calls it a trial ending when the only subscription was an abandoned checkout', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    $workspace->forceFill(['hosted_free_grandfathered_at' => null, 'pro_trial_used_at' => now()->subDays(20)])->save();
    $workspace->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_abandoned',
        'stripe_status' => 'incomplete_expired',
        'stripe_price' => 'price_pro_monthly_test',
        'quantity' => 1,
    ]);

    livewire(Billing::class)
        ->assertSee(__('cloud::billing.paused.heading.trial_ended'))
        ->assertDontSee(__('cloud::billing.paused.heading.subscription_ended'));
});

it('tells a member of a paused workspace who can reopen it, without checkout controls', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    $workspace->forceFill(['hosted_free_grandfathered_at' => null, 'pro_trial_used_at' => now()->subDays(20), 'paused_at' => now()->subDays(20)])->save();
    $member = User::factory()->create();
    $workspace->users()->attach($member, ['role' => 'member']);

    test()->actingAs($member);
    resolve(CurrentWorkspace::class)->set($workspace->refresh());

    livewire(Billing::class)
        ->assertSee(__('cloud::billing.paused.member_body_trial', ['owner' => $workspace->owner->name, 'workspace' => $workspace->name]))
        ->assertDontSee(__('cloud::billing.paused.continue'));
});

/** @return array{0: User, 1: Workspace} */
function pausedTrialWorkspace(): array
{
    [$owner, $workspace] = billingPageOwner();
    $workspace->forceFill([
        'hosted_free_grandfathered_at' => null,
        'plan' => Plan::Baseline,
        'trial_ends_at' => null,
        'pro_trial_used_at' => now()->subDays(15),
        'paused_at' => now()->subDays(15),
    ])->save();

    return [$owner, $workspace];
}

function actingAsMemberOf(Workspace $workspace): void
{
    $member = User::factory()->create();
    $workspace->users()->attach($member, ['role' => 'admin']);

    test()->actingAs($member);
    resolve(CurrentWorkspace::class)->set($workspace->refresh());
}

it('offers the owner a trial extension under the help prompt on the paused screen', function (): void {
    withHostedBilling();

    [, $workspace] = pausedTrialWorkspace();

    $this->get(Billing::getUrl(panel: 'app', tenant: $workspace))
        ->assertOk()
        ->assertSeeInOrder([__('cloud::billing.paused.help'), __('cloud::billing.paused.extend'), __('cloud::billing.paused.contact')]);
});

it('offers the extension during an inactivity countdown but not after an owner request', function (DeletionReason $reason, bool $offered): void {
    withHostedBilling();

    [, $workspace] = pausedTrialWorkspace();
    $workspace->forceFill(['scheduled_deletion_at' => now()->addDays(14), 'deletion_reason' => $reason])->save();

    $page = $this->get(Billing::getUrl(panel: 'app', tenant: $workspace))->assertOk();

    $offered
        ? $page->assertSee(__('cloud::billing.paused.extend'))
        : $page->assertDontSee(__('cloud::billing.paused.extend'));
})->with([
    'inactivity' => [DeletionReason::Inactivity, true],
    'requested' => [DeletionReason::Requested, false],
]);

it('cancels an inactivity countdown when the owner extends from the paused screen', function (): void {
    withHostedBilling();

    [, $workspace] = pausedTrialWorkspace();
    $workspace->forceFill(['scheduled_deletion_at' => now()->addDays(14), 'deletion_reason' => DeletionReason::Inactivity])->save();

    livewire(Billing::class)->call('extendTrial');

    expect($workspace->refresh()->scheduled_deletion_at)->toBeNull()
        ->and($workspace->deletion_reason)->toBeNull();
});

it('extends the trial from the paused screen and reopens the workspace', function (): void {
    withHostedBilling();

    [, $workspace] = pausedTrialWorkspace();

    livewire(Billing::class)
        ->call('extendTrial')
        ->assertNotified(
            Notification::make()
                ->title(__('cloud::billing.paused.extended.title'))
                ->body(__('cloud::billing.paused.extended.body', ['days' => Workspace::TRIAL_EXTENSION_DAYS]))
                ->success(),
        )
        ->assertRedirect(Billing::getUrl());

    expect($workspace->refresh()->billingStatus())->toBe(BillingStatus::Trialing);

    $this->get(Billing::getUrl(panel: 'app', tenant: $workspace))
        ->assertOk()
        ->assertDontSee(__('cloud::billing.paused.extend'))
        ->assertSee(__('cloud::billing.usage.title'));
});

it('meters an extended trial against the Free allowance', function (): void {
    withHostedBilling();

    [, $workspace] = pausedTrialWorkspace();

    livewire(Billing::class)->call('extendTrial');

    expect($workspace->refresh()->trial_extended_at)->not->toBeNull();

    livewire(Billing::class)
        ->assertSee(__('cloud::billing.usage.trial_used', ['used' => 0, 'allowance' => number_format(Plan::Baseline->credits())]))
        ->assertSee(__('cloud::billing.usage.awaiting_payment'))
        ->assertDontSee(' of '.number_format(Plan::Pro->credits()));
});

it('hides the extension once it was used', function (): void {
    withHostedBilling();

    [, $workspace] = pausedTrialWorkspace();
    $workspace->forceFill(['trial_extended_at' => now()->subDay()])->save();

    livewire(Billing::class)
        ->assertSee(__('cloud::billing.paused.continue'))
        ->assertDontSee(__('cloud::billing.paused.extend'));
});

it('tells the owner of a paused trial workspace it is deleted after 60 days with no sign-in', function (): void {
    withHostedBilling();

    [, $workspace] = pausedTrialWorkspace();

    livewire(Billing::class)
        ->assertSee(__('cloud::billing.paused.owner_body_trial', ['workspace' => $workspace->name]))
        ->assertDontSee(__('cloud::billing.paused.owner_body', ['workspace' => $workspace->name]));
});

it('promises no 60-day deletion to a paused trial workspace already scheduled for deletion', function (): void {
    withHostedBilling();

    [, $workspace] = pausedTrialWorkspace();
    $workspace->forceFill(['scheduled_deletion_at' => now()->addDays(30), 'deletion_reason' => DeletionReason::Requested])->save();

    livewire(Billing::class)
        ->assertSee(__('cloud::billing.paused.owner_body', ['workspace' => $workspace->name]))
        ->assertDontSee(__('cloud::billing.paused.owner_body_trial', ['workspace' => $workspace->name]));
});

it('promises no 60-day deletion to a paused trial workspace that bought a credit pack', function (): void {
    withHostedBilling();

    [, $workspace] = pausedTrialWorkspace();
    AiCreditTransaction::factory()->create(['workspace_id' => $workspace->getKey(), 'type' => AiCreditType::Purchase]);

    livewire(Billing::class)
        ->assertSee(__('cloud::billing.paused.owner_body', ['workspace' => $workspace->name]))
        ->assertDontSee(__('cloud::billing.paused.owner_body_trial', ['workspace' => $workspace->name]));

    actingAsMemberOf($workspace);

    livewire(Billing::class)
        ->assertSee(__('cloud::billing.paused.member_body', ['owner' => $workspace->owner->name, 'workspace' => $workspace->name]))
        ->assertDontSee(__('cloud::billing.paused.member_body_trial', ['owner' => $workspace->owner->name, 'workspace' => $workspace->name]));
});

it('hides the extension from a member', function (): void {
    withHostedBilling();

    [, $workspace] = pausedTrialWorkspace();
    actingAsMemberOf($workspace);

    livewire(Billing::class)
        ->assertSee(__('cloud::billing.paused.member_body_trial', ['owner' => $workspace->owner->name, 'workspace' => $workspace->name]))
        ->assertDontSee(__('cloud::billing.paused.extend'));
});

it('refuses a member who calls the extension directly', function (): void {
    withHostedBilling();

    [, $workspace] = pausedTrialWorkspace();
    actingAsMemberOf($workspace);

    livewire(Billing::class)
        ->call('extendTrial')
        ->assertNotified(__('cloud::billing.trial.extend_owner_only'))
        ->assertNoRedirect();

    $workspace->refresh();

    expect($workspace->trial_extended_at)->toBeNull()
        ->and($workspace->trial_ends_at)->toBeNull()
        ->and($workspace->plan)->toBe(Plan::Baseline);
});

it('refuses a second extension called directly', function (): void {
    withHostedBilling();

    [, $workspace] = pausedTrialWorkspace();
    $workspace->forceFill(['trial_extended_at' => now()->subDay()])->save();

    livewire(Billing::class)
        ->call('extendTrial')
        ->assertNotified(__('cloud::billing.trial.not_available'))
        ->assertNoRedirect();

    expect($workspace->refresh()->trial_ends_at)->toBeNull();
});

it('tells a member of a paused workspace whose owner was deleted who can reopen it', function (): void {
    withHostedBilling();

    [$owner, $workspace] = billingPageOwner();
    $workspace->forceFill(['hosted_free_grandfathered_at' => null, 'pro_trial_used_at' => now()->subDays(20)])->save();
    $member = User::factory()->create();
    $workspace->users()->attach($member, ['role' => 'member']);
    $owner->delete();

    test()->actingAs($member);
    resolve(CurrentWorkspace::class)->set($workspace->refresh());

    livewire(Billing::class)
        ->assertOk()
        ->assertSee(__('cloud::billing.paused.member_body_ownerless', ['workspace' => $workspace->name]));
});

it('tells the owner when paid activation takes longer than expected', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    $workspace->forceFill(['hosted_free_grandfathered_at' => null, 'pro_trial_used_at' => now()->subDays(20)])->save();

    livewire(Billing::class, ['checkout' => 'success'])
        ->assertSee(__('cloud::billing.upgrade.activating'))
        ->assertSee(__('cloud::billing.upgrade.activation_delayed_title'));
});

it('lets a paused user switch to another of their workspaces by name and logo', function (): void {
    withHostedBilling();

    Storage::fake('public');
    [$user, $workspace] = billingPageOwner();
    $workspace->forceFill(['hosted_free_grandfathered_at' => null])->save();
    $other = Workspace::factory()->create(['user_id' => $user->getKey(), 'name' => 'Northwind Traders', 'personal_workspace' => false]);
    $other->addMedia(UploadedFile::fake()->image('northwind-logo.png'))
        ->toMediaCollection(Workspace::LOGO_MEDIA_COLLECTION);
    test()->actingAs($user->fresh());

    livewire(Billing::class)
        ->assertSee(__('cloud::billing.paused.switch'))
        ->assertSee('Northwind Traders')
        ->assertSee(route('app.home', $other), false)
        ->assertSee('northwind-logo.png', false);
});

it('keeps polling while checkout activation is pending, then opens the workspace', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    $workspace->forceFill(['hosted_free_grandfathered_at' => null, 'pro_trial_used_at' => now()->subDays(20)])->save();

    $page = livewire(Billing::class, ['checkout' => 'success'])
        ->assertSee(__('cloud::billing.upgrade.activating'))
        ->call('reopenWhenActive')
        ->assertNoRedirect();

    $workspace->forceFill(['plan' => Plan::Enterprise])->save();

    $page->call('reopenWhenActive')->assertRedirect(route('app.home', $workspace));
});

it('lists the MCP server on the authenticated billing page', function (): void {
    withHostedBilling();

    billingPageOwner();

    livewire(Billing::class)
        ->assertSee('REST API and MCP server');
});

it('starts a trial via the page action', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();

    livewire(Billing::class)->call('startTrial')->assertNoRedirect();

    expect($workspace->refresh()->plan)->toBe(Plan::Pro)
        ->and($workspace->onGenericTrial())->toBeTrue();
});

it('refuses a second trial on a workspace even when called directly', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    $workspace->forceFill(['pro_trial_used_at' => now()])->save();

    livewire(Billing::class)->call('startTrial');

    expect($workspace->refresh()->plan)->toBe(Plan::Baseline)
        ->and($workspace->onGenericTrial())->toBeFalse();
});

it('blocks the trial action for non-owners', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    $member = User::factory()->create();
    $workspace->users()->attach($member, ['role' => 'admin']);

    test()->actingAs($member);
    resolve(CurrentWorkspace::class)->set($workspace->refresh());

    livewire(Billing::class)->call('startTrial');

    expect($workspace->refresh()->plan)->toBe(Plan::Baseline);
});

it('shows trialing state with subscribe CTA', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    $workspace->forceFill(['plan' => Plan::Pro, 'trial_ends_at' => now()->addDays(10)])->save();

    livewire(Billing::class)
        ->assertSee(__('cloud::billing.trial.active_title'))
        ->assertSee(__('cloud::billing.subscribe.button'));
});

it('meters a running trial against the trial allowance', function (): void {
    withHostedBilling();

    [$user, $workspace] = billingPageOwner();
    $workspace->forceFill(['hosted_free_grandfathered_at' => null])->save();
    resolve(StartProTrial::class)->execute($user, $workspace);

    livewire(Billing::class)
        ->assertSee(' of '.number_format(Plan::trialCredits()).' trial credits used')
        ->assertSee(__('cloud::billing.usage.awaiting_payment'))
        ->assertDontSee(' of '.number_format(Plan::Pro->credits()))
        ->assertDontSee(__('cloud::billing.usage.resets', ['date' => '']));
});

it('names the workspace holding the trial credits instead of metering an empty budget', function (): void {
    withHostedBilling();

    [$user, $workspace] = billingPageOwner();
    $holder = Workspace::factory()->create(['user_id' => $user->getKey(), 'name' => "O'Neil & Co Sales", 'personal_workspace' => false]);
    DB::table('trial_credit_grants')->insert(['user_id' => $user->getKey(), 'workspace_id' => $holder->getKey()]);
    $workspace->forceFill(['hosted_free_grandfathered_at' => null, 'plan' => Plan::Pro, 'trial_ends_at' => now()->addDays(10)])->save();
    resolve(CreditService::class)->resetPeriod($workspace);

    livewire(Billing::class)
        ->assertSee(__('cloud::billing.usage.budget_elsewhere', ['workspace' => "O'Neil & Co Sales"]))
        ->assertDontSee(__('cloud::billing.usage.budget_elsewhere_deleted'))
        ->assertDontSee('trial credits used')
        ->assertDontSee(__('cloud::billing.usage.awaiting_payment'));
});

it('says the trial credits went to a deleted workspace when their workspace is gone', function (): void {
    withHostedBilling();

    [$user, $workspace] = billingPageOwner();
    DB::table('trial_credit_grants')->insert(['user_id' => $user->getKey(), 'workspace_id' => (string) Str::ulid()]);
    $workspace->forceFill(['hosted_free_grandfathered_at' => null, 'plan' => Plan::Pro, 'trial_ends_at' => now()->addDays(10)])->save();
    resolve(CreditService::class)->resetPeriod($workspace);

    livewire(Billing::class)
        ->assertSee(__('cloud::billing.usage.budget_elsewhere_deleted'))
        ->assertDontSee('trial credits used');
});

it('shows manage state for an active subscription', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    $workspace->forceFill(['plan' => Plan::Pro])->save();
    $workspace->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_live',
        'stripe_status' => 'active',
        'stripe_price' => 'price_pro_monthly_test',
        'quantity' => 1,
    ]);

    livewire(Billing::class)
        ->assertSee(__('cloud::billing.manage.button'))
        ->assertDontSee(__('cloud::billing.upgrade.button', ['plan' => 'Cloud Pro']));
});

it('says when the first charge lands instead of claiming the plan renews', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    $workspace->forceFill(['plan' => Plan::Pro])->save();
    $workspace->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_test_trialing',
        'stripe_status' => 'trialing',
        'stripe_price' => 'price_pro_yearly_test',
        'quantity' => 1,
        'trial_ends_at' => now()->addDays(9),
    ]);

    livewire(Billing::class)
        ->assertSee(__('cloud::billing.manage.first_charge', ['date' => now()->addDays(9)->toFormattedDateString()]))
        ->assertDontSee(__('cloud::billing.manage.auto_renews'));
});

it('tells the owner a Stripe trial is active when Stripe sends no trial end date', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    $workspace->forceFill(['plan' => Plan::Pro])->save();
    $workspace->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_test_trialing_undated',
        'stripe_status' => 'trialing',
        'stripe_price' => 'price_pro_monthly_test',
        'quantity' => 1,
    ]);

    livewire(Billing::class)
        ->assertSee(__('cloud::billing.trial.active_title'))
        ->assertDontSee(__('enums/billing-status.descriptions.trialing'));
});

it('names Cloud Pro while a subscription is active on a workspace without a paid plan', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    $workspace->forceFill(['plan' => Plan::Baseline, 'hosted_free_grandfathered_at' => null])->save();
    $workspace->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_unmapped_price',
        'stripe_status' => 'active',
        'stripe_price' => null,
        'quantity' => 1,
    ]);

    livewire(Billing::class)
        ->assertSeeHtml('>'.e(__('billing.plans.cloud_pro')).'</h2>')
        ->assertDontSeeHtml('>'.e(__('billing.title')).'</h2>');
});

it('shows cancellation-scheduled state on grace period', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    $workspace->forceFill(['plan' => Plan::Pro])->save();
    $workspace->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_grace',
        'stripe_status' => 'active',
        'stripe_price' => 'price_pro_monthly_test',
        'quantity' => 1,
        'ends_at' => now()->addDays(9),
    ]);

    livewire(Billing::class)->assertSee(__('cloud::billing.manage.cancel_scheduled_title'));
});

it('shows past-due warning', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    $workspace->forceFill(['plan' => Plan::Pro])->save();
    $workspace->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_due',
        'stripe_status' => 'past_due',
        'stripe_price' => 'price_pro_monthly_test',
        'quantity' => 1,
    ]);

    livewire(Billing::class)
        ->assertSee(__('cloud::billing.manage.past_due_title'))
        ->assertSee(__('cloud::billing.manage.past_due_tagline'))
        ->assertDontSee(__('cloud::billing.manage.auto_renews'))
        ->assertDontSee(__('cloud::billing.manage.title'));
});

it('meters a past-due workspace against the allowance it will be refilled with', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    $workspace->forceFill(['plan' => Plan::Pro])->save();
    $workspace->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_due_allowance',
        'stripe_status' => 'past_due',
        'stripe_price' => 'price_pro_monthly_test',
        'quantity' => 1,
    ]);
    DB::table('paid_subscriptions')->insert(['stripe_id' => 'sub_due_allowance', 'invoice_id' => 'in_paid', 'paid_at' => now()]);

    AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->update([
        'credits_remaining' => 0,
        'credits_used' => Plan::Baseline->credits(),
    ]);

    livewire(Billing::class)
        ->assertSee(' of '.number_format(Plan::Baseline->credits()).' monthly credits used')
        ->assertDontSee(' of '.number_format(Plan::Pro->credits()).' monthly credits used')
        ->assertSee('100%');
});

it('shows enterprise manual state without upgrade actions', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    $workspace->forceFill(['plan' => Plan::Enterprise])->save();

    livewire(Billing::class)
        ->assertSee(__('cloud::billing.enterprise.title'))
        ->assertDontSee(__('cloud::billing.upgrade.button', ['plan' => 'Cloud Pro']));
});

it('keeps the Enterprise title and body on an Enterprise plan', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    $workspace->forceFill(['plan' => Plan::Enterprise])->save();

    livewire(Billing::class)
        ->assertSee(__('cloud::billing.enterprise.title'))
        ->assertSee(__('cloud::billing.enterprise.body'));
});

it('shows Enterprise as a managed plan with its allowance and no upgrade actions', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    $workspace->forceFill(['plan' => Plan::Enterprise])->save();

    livewire(Billing::class)
        ->assertSee(__('billing.plans.enterprise'))
        ->assertSee(__('cloud::billing.enterprise.title'))
        ->assertSee(' of '.number_format(Plan::Enterprise->credits()).' monthly credits used')
        ->assertDontSee(__('billing.plans.cloud_pro'))
        ->assertDontSee(__('billing.plans.cloud_scale'))
        ->assertDontSee(__('cloud::billing.upgrade.button', ['plan' => 'Cloud Pro']));
});

it('shows a managed plan, not a pending activation, when a checkout returns', function (Plan $plan): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    $workspace->forceFill(['plan' => $plan])->save();

    livewire(Billing::class, ['checkout' => Billing::CHECKOUT_SUCCESS])
        ->assertSee(__('cloud::billing.status.managed'))
        ->assertDontSee(__('cloud::billing.upgrade.activating'));
})->with([Plan::Enterprise]);

it('renders read-only info for members', function (): void {
    withHostedBilling();

    config()->set('services.stripe.credit_packs.small', ['price' => 'price_credits_1k_test', 'credits' => 1000]);
    [, $workspace] = billingPageOwner();
    $member = User::factory()->create();
    $workspace->users()->attach($member, ['role' => 'member']);

    test()->actingAs($member);
    resolve(CurrentWorkspace::class)->set($workspace->refresh());

    livewire(Billing::class)
        ->assertSee(__('cloud::billing.member.ask_owner', ['owner' => $workspace->owner->name]))
        ->assertDontSee(__('cloud::billing.trial.start_button'))
        ->assertDontSee(__('cloud::billing.packs.buy', ['credits' => number_format(1000)]));
});

it('shows buy-credit buttons to an owner with a paid subscription', function (): void {
    withHostedBilling();

    config()->set('services.stripe.credit_packs.small', ['price' => 'price_credits_1k_test', 'credits' => 1000]);
    [, $workspace] = billingPageOwner();
    proPageSubscription($workspace);
    rememberRenewal('sub_summary');
    DB::table('paid_subscriptions')->insert(['stripe_id' => 'sub_summary', 'invoice_id' => 'in_paid', 'paid_at' => now()]);

    livewire(Billing::class)->assertSee(__('cloud::billing.packs.buy', ['credits' => number_format(1000)]));
});

it('hides buy-credit buttons when no pack price is configured', function (): void {
    withHostedBilling();

    config()->set('services.stripe.credit_packs', [
        'small' => ['price' => null, 'credits' => 1000],
        'large' => ['price' => null, 'credits' => 5000],
    ]);
    billingPageOwner();

    livewire(Billing::class)->assertDontSee(__('cloud::billing.packs.buy', ['credits' => number_format(1000)]));
});

it('refuses buyCredits for a paused workspace', function (): void {
    withHostedBilling();

    config()->set('services.stripe.credit_packs.small', ['price' => 'price_credits_1k_test', 'credits' => 1000]);
    [, $workspace] = billingPageOwner();
    $workspace->forceFill(['hosted_free_grandfathered_at' => null, 'trial_ends_at' => now()->subDay(), 'plan' => Plan::Baseline])->save();

    livewire(Billing::class)
        ->call('buyCredits', 'small')
        ->assertNoRedirect()
        ->assertNotNotified();
});

it('refuses buyCredits for a non-owner', function (): void {
    withHostedBilling();

    config()->set('services.stripe.credit_packs.small', ['price' => 'price_credits_1k_test', 'credits' => 1000]);
    [, $workspace] = billingPageOwner();
    $member = User::factory()->create();
    $workspace->users()->attach($member, ['role' => 'admin']);

    test()->actingAs($member);
    resolve(CurrentWorkspace::class)->set($workspace->refresh());

    livewire(Billing::class)
        ->call('buyCredits', 'small')
        ->assertNoRedirect()
        ->assertNotNotified();
});

it('shows the purchased portion of the balance', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();

    AiCreditBalance::query()->updateOrCreate(['workspace_id' => $workspace->getKey()], [
        'credits_remaining' => 500,
        'credits_used' => 0,
        'purchased_credits' => 200,
        'period_starts_at' => now()->startOfMonth(),
        'period_ends_at' => now()->endOfMonth(),
    ]);

    livewire(Billing::class)->assertSee(__('cloud::billing.packs.balance_split', ['purchased' => number_format(200)]));
});

function grantCreditPackSession(Workspace $workspace, string $sessionId): void
{
    AiCreditTransaction::factory()->create([
        'workspace_id' => $workspace->getKey(),
        'type' => AiCreditType::Purchase,
        'idempotency_key' => GrantPurchasedCredits::IDEMPOTENCY_PREFIX.$sessionId,
    ]);
}

it('shows a fulfilment-pending notice while the returned checkout session is not granted yet', function (): void {
    withHostedBilling();

    billingPageOwner();

    livewire(Billing::class, ['credits' => 'cs_test_pending'])
        ->assertSee(__('cloud::billing.packs.fulfilling_title'));
});

it('hides the fulfilment-pending notice once the checkout session was granted', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    grantCreditPackSession($workspace, 'cs_test_paid');

    livewire(Billing::class, ['credits' => 'cs_test_paid'])
        ->assertDontSee(__('cloud::billing.packs.fulfilling_title'));
});

it('clears the fulfilment-pending notice on the next poll after the grant lands', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();

    $page = livewire(Billing::class, ['credits' => 'cs_test_arriving'])
        ->assertSee(__('cloud::billing.packs.fulfilling_title'));

    grantCreditPackSession($workspace, 'cs_test_arriving');

    $page->call('$refresh')
        ->assertDontSee(__('cloud::billing.packs.fulfilling_title'));
});

it('keeps the notice when only another workspace was granted that session', function (): void {
    withHostedBilling();

    billingPageOwner();
    grantCreditPackSession(Workspace::factory()->create(), 'cs_test_elsewhere');

    livewire(Billing::class, ['credits' => 'cs_test_elsewhere'])
        ->assertSee(__('cloud::billing.packs.fulfilling_title'));
});

it('shows no fulfilment-pending notice on a return url that carries no checkout session', function (): void {
    withHostedBilling();

    billingPageOwner();

    livewire(Billing::class, ['credits' => 'success'])
        ->assertDontSee(__('cloud::billing.packs.fulfilling_title'));
});

it('does not show the fulfilment-pending notice without the credits query param', function (): void {
    withHostedBilling();

    billingPageOwner();

    livewire(Billing::class)
        ->assertDontSee(__('cloud::billing.packs.fulfilling_title'));
});

it('uses the plan allowance as the meter denominator, not remaining plus used', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    $workspace->forceFill(['plan' => Plan::Pro])->save();

    AiCreditBalance::query()->updateOrCreate(['workspace_id' => $workspace->getKey()], [
        'credits_remaining' => 500,
        'credits_used' => 75,
        'purchased_credits' => 200,
        'period_starts_at' => now()->startOfMonth(),
        'period_ends_at' => now()->endOfMonth(),
    ]);

    livewire(Billing::class)
        ->assertSee(' of '.number_format(Plan::Pro->credits()).' monthly credits used')
        ->assertDontSee(' of '.number_format(575).' monthly credits used')
        ->assertDontSee(' of '.number_format(375).' monthly credits used');
});

it('keeps the plan allowance as the denominator once the monthly allowance is exhausted and purchased credits are being spent', function (): void {
    withHostedBilling();

    // Old formula (remaining + used - purchased) collapsed to `used` here,
    // rendering "N / N" at 100% with the plan's real allowance nowhere in sight.
    [, $workspace] = billingPageOwner();
    $workspace->forceFill(['plan' => Plan::Pro])->save();

    AiCreditBalance::query()->updateOrCreate(['workspace_id' => $workspace->getKey()], [
        'credits_remaining' => 50,
        'credits_used' => 2050,
        'purchased_credits' => 50,
        'period_starts_at' => now()->startOfMonth(),
        'period_ends_at' => now()->endOfMonth(),
    ]);

    livewire(Billing::class)
        ->assertSee(' of '.number_format(Plan::Pro->credits()).' monthly credits used')
        ->assertDontSee(' of '.number_format(2050).' monthly credits used');
});

it('offers owners an Enterprise conversation without changing their plan', function (): void {
    withHostedBilling();

    config()->set('app.url', 'https://marketing.test');
    [, $workspace] = billingPageOwner();

    livewire(Billing::class)
        ->assertSee('From $20,000 / year')
        ->assertSeeHtml('href="https://marketing.test/contact?plan=enterprise"');

    expect($workspace->refresh()->plan)->toBe(Plan::Baseline);
});

it('reads the Enterprise offer as two sentences', function (): void {
    withHostedBilling();

    billingPageOwner();

    livewire(Billing::class)
        ->assertSee('We build it around how you work. Scope and price agreed before you sign.');
});

it('keeps the buyer-naming pricing taglines out of the plan picker', function (): void {
    withHostedBilling();

    billingPageOwner();

    livewire(Billing::class)
        ->assertSee(__('cloud::billing.pro_plan.tagline'))
        ->assertDontSee('For one seller with a named list');
});

it('does not offer Enterprise purchases to workspace members', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    $member = User::factory()->create();
    $workspace->users()->attach($member, ['role' => 'member']);
    test()->actingAs($member);
    resolve(CurrentWorkspace::class)->set($workspace->refresh());

    livewire(Billing::class)
        ->assertDontSee('From $20,000 / year');
});

it('keeps an Enterprise grant managed after an older subscription ended', function (): void {
    withHostedBilling();

    config()->set('app.url', 'https://marketing.test');
    [, $workspace] = billingPageOwner();
    $workspace->forceFill(['plan' => Plan::Enterprise])->save();
    $workspace->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_old_pro',
        'stripe_status' => 'canceled',
        'stripe_price' => 'price_pro_monthly_test',
        'quantity' => 1,
        'ends_at' => now()->subDay(),
    ]);

    livewire(Billing::class)
        ->assertSee(__('cloud::billing.enterprise.body'))
        ->assertSee('Contact your Relaticle team')
        ->assertSeeHtml('href="https://marketing.test/contact"')
        ->assertDontSee(__('cloud::billing.upgrade.button', ['plan' => 'Cloud Pro']))
        ->assertDontSee('From $20,000 / year');
});

it('keeps a managed plan clear while an older Pro subscription is canceling', function (Plan $plan): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    $workspace->forceFill(['plan' => $plan, 'trial_ends_at' => now()->addDays(5)])->save();
    $workspace->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_enterprise_old_grace',
        'stripe_status' => 'active',
        'stripe_price' => 'price_pro_monthly_test',
        'quantity' => 1,
        'ends_at' => now()->addDays(9),
    ]);

    livewire(Billing::class)
        ->assertSee(__('cloud::billing.status.managed'))
        ->assertSee('Your current plan is unchanged.')
        ->assertDontSee('After that, workspace access pauses.')
        ->assertDontSee(__('cloud::billing.trial.active_title'));
})->with([Plan::Enterprise]);

it('keeps the managed allowance when an older Pro subscription is past due', function (Plan $plan): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    $workspace->forceFill(['plan' => $plan])->save();
    $workspace->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_enterprise_old_due',
        'stripe_status' => 'past_due',
        'stripe_price' => 'price_pro_monthly_test',
        'quantity' => 1,
    ]);

    livewire(Billing::class)
        ->assertSee(' of '.number_format($plan->credits()).' monthly credits used')
        ->assertSee('Your previous subscription has a payment issue.')
        ->assertDontSee(__('cloud::billing.manage.past_due_body'));
})->with([Plan::Enterprise]);

it('identifies a manually managed Pro plan without calling it Enterprise', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    $workspace->forceFill(['plan' => Plan::Pro])->save();

    livewire(Billing::class)
        ->assertSee('Your plan is managed by Relaticle')
        ->assertDontSee(__('cloud::billing.enterprise.title'));
});

it('names Cloud Pro, not the legacy free plan, on a grandfathered workspace granted Pro', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    $workspace->forceFill(['plan' => Plan::Pro])->save();

    livewire(Billing::class)
        ->assertSeeHtml('>'.e(__('billing.plans.cloud_pro')).'</h2>')
        ->assertSee(__('cloud::billing.pro_plan.tagline'))
        ->assertDontSee(__('cloud::billing.legacy_free.tagline'));
});

it('shows spendable credits separately after the monthly allowance is exhausted', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    $workspace->forceFill(['plan' => Plan::Pro])->save();
    AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->update([
        'credits_remaining' => 150,
        'credits_used' => 2050,
        'purchased_credits' => 150,
    ]);

    livewire(Billing::class)
        ->assertSeeInOrder(['150', __('cloud::billing.usage.available_label')])
        ->assertSee('2,050 credits used this period')
        ->assertSee('100%');
});

afterEach(function (): void {
    StripeRecorder::uninstall();
});

function managedPageWorkspace(Workspace $workspace, string $status = 'active', Plan $plan = Plan::Enterprise, ?Plan $held = null): Subscription
{
    config()->set('services.stripe.products.enterprise', 'prod_enterprise_test');

    $workspace->forceFill(['plan' => $held ?? $plan, 'stripe_id' => 'cus_managed_page'])->save();

    $subscription = $workspace->subscriptions()->create([
        'type' => 'managed',
        'stripe_id' => 'sub_managed_page',
        'stripe_status' => $status,
        'stripe_price' => 'price_inline_managed_page',
        'quantity' => 1,
    ]);
    $subscription->items()->create([
        'stripe_id' => 'si_managed_page',
        'stripe_product' => $plan->stripeProduct(),
        'stripe_price' => 'price_inline_managed_page',
        'quantity' => 1,
    ]);

    return $subscription;
}

function cacheManagedRenewalForPage(): void
{
    Cache::forever(Renewal::cacheKey('sub_managed_page'), [
        'renews_at' => now()->addMonths(6)->getTimestamp(),
        'amount' => 70800,
        'currency' => 'usd',
    ]);
}

it('shows the managed renewal date and amount', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    managedPageWorkspace($workspace);
    cacheManagedRenewalForPage();

    livewire(Billing::class)
        ->assertSee('Renews '.now()->addMonths(6)->toFormattedDateString())
        ->assertSee('$708')
        ->assertSee(__('cloud::billing.manage.button'));
});

it('shows the managed renewal beside the cancelled Pro subscription it replaced', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    $workspace->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_replaced_pro',
        'stripe_status' => 'canceled',
        'stripe_price' => 'price_pro_monthly_test',
        'quantity' => 1,
        'ends_at' => now()->subDay(),
        'created_at' => now()->subMonth(),
    ])->items()->create([
        'stripe_id' => 'si_replaced_pro',
        'stripe_product' => 'prod_pro_test',
        'stripe_price' => 'price_pro_monthly_test',
        'quantity' => 1,
    ]);
    managedPageWorkspace($workspace);
    cacheManagedRenewalForPage();

    livewire(Billing::class)
        ->assertSee('Renews '.now()->addMonths(6)->toFormattedDateString())
        ->assertSee(__('cloud::billing.manage.button'));
});

it('omits the renewal line when nothing is cached and asks Stripe for it in the background', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    managedPageWorkspace($workspace);

    livewire(Billing::class)
        ->assertDontSee('Renews')
        ->assertSee(__('cloud::billing.manage.button'));

    Queue::assertPushed(RefreshRenewal::class, fn (RefreshRenewal $job): bool => $job->stripeSubscriptionId === 'sub_managed_page');
});

it('warns the owner when the managed invoice is overdue', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    managedPageWorkspace($workspace, 'past_due');

    livewire(Billing::class)
        ->assertSee(__('cloud::billing.managed.overdue_title', ['plan' => 'Enterprise']))
        ->assertSee(__('cloud::billing.managed.overdue_body', ['button' => __('cloud::billing.manage.button')]))
        ->assertSee('Pay it from '.__('cloud::billing.manage.button').' to keep the plan.');
});

it('marks an overdue managed plan past due with a pay button in its banner', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    managedPageWorkspace($workspace, 'past_due');

    $html = livewire(Billing::class)
        ->assertSee(__('cloud::billing.status.past_due'))
        ->assertDontSee(__('cloud::billing.status.managed'))
        ->assertSee(__('cloud::billing.managed.tagline_portal'))
        ->assertDontSee(__('cloud::billing.manage.past_due_title'))
        ->html();

    expect(substr_count($html, 'wire:click="managePortal"'))->toBe(2);
});

it('keeps the plain managed tagline when no subscription bills the plan', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    $workspace->forceFill(['plan' => Plan::Enterprise])->save();

    livewire(Billing::class)
        ->assertSee(__('cloud::billing.managed.tagline'))
        ->assertSee(__('cloud::billing.status.managed'));
});

it('hides the renewal line while the managed invoice is overdue', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    managedPageWorkspace($workspace, 'past_due');
    cacheManagedRenewalForPage();

    livewire(Billing::class)
        ->assertSee(__('cloud::billing.managed.overdue_title', ['plan' => 'Enterprise']))
        ->assertDontSee('Renews');
});

it('hides the renewal line once the managed plan is set to cancel', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    managedPageWorkspace($workspace)->forceFill(['ends_at' => now()->addDays(10)])->save();
    cacheManagedRenewalForPage();

    livewire(Billing::class)->assertDontSee('Renews');
});

it('ignores a managed subscription that sells a plan the workspace does not hold', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    managedPageWorkspace($workspace, 'past_due', Plan::Enterprise, held: Plan::Pro);
    cacheManagedRenewalForPage();

    livewire(Billing::class)
        ->assertDontSee(__('cloud::billing.managed.overdue_title', ['plan' => 'Enterprise']))
        ->assertDontSee('Renews')
        ->assertDontSee(__('cloud::billing.manage.button'));
});

it('shows no overdue warning while the managed invoice is current', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    managedPageWorkspace($workspace);

    livewire(Billing::class)
        ->assertDontSee(__('cloud::billing.managed.overdue_title', ['plan' => 'Enterprise']));
});

it('opens the Stripe portal with the managed configuration', function (): void {
    withHostedBilling();

    config()->set('services.stripe.portal_configurations.managed', 'bpc_managed_test');
    config()->set('cashier.secret', 'sk_test_fake');
    $recorder = StripeRecorder::install();
    [, $workspace] = billingPageOwner();
    managedPageWorkspace($workspace);

    livewire(Billing::class)->call('managePortal');

    expect($recorder->paramsFor('/billing_portal/sessions')['configuration'])->toBe('bpc_managed_test')
        ->and($recorder->paramsFor('/billing_portal/sessions')['customer'])->toBe('cus_managed_page');
});

it('opens the default Stripe portal when no managed configuration is set', function (): void {
    withHostedBilling();

    config()->set('services.stripe.portal_configurations.managed', null);
    config()->set('cashier.secret', 'sk_test_fake');
    $recorder = StripeRecorder::install();
    [, $workspace] = billingPageOwner();
    managedPageWorkspace($workspace);

    livewire(Billing::class)->call('managePortal');

    expect($recorder->paramsFor('/billing_portal/sessions'))->not->toHaveKey('configuration');
});

it('shows a member the managed plan without billing controls', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    managedPageWorkspace($workspace, 'past_due');
    cacheManagedRenewalForPage();
    $member = User::factory()->create();
    $workspace->users()->attach($member, ['role' => 'member']);

    test()->actingAs($member);
    resolve(CurrentWorkspace::class)->set($workspace->refresh());

    livewire(Billing::class)
        ->assertSee(__('billing.plans.enterprise'))
        ->assertSee(__('cloud::billing.member.ask_owner', ['owner' => $workspace->owner->name]))
        ->assertDontSee(__('cloud::billing.manage.button'))
        ->assertDontSee('Renews')
        ->assertDontSee(__('cloud::billing.managed.overdue_title', ['plan' => 'Enterprise']));
});

it('links the paused screen to the public pages in the owner language', function (): void {
    withHostedBilling();

    config()->set('app.url', 'https://marketing.test');
    [$owner, $workspace] = billingPageOwner();
    $owner->forceFill(['locale' => 'de'])->save();
    $workspace->forceFill([
        'hosted_free_grandfathered_at' => null,
        'plan' => Plan::Pro,
        'pro_trial_used_at' => now()->subDays(14),
        'trial_ends_at' => now()->subHour(),
    ])->save();

    $this->get(Billing::getUrl(panel: 'app', tenant: $workspace))
        ->assertOk()
        ->assertSee('href="https://marketing.test/de/contact"', false)
        ->assertSee('href="https://marketing.test/de/privacy-policy"', false)
        ->assertDontSee('href="https://marketing.test/contact"', false);
});

it('links the enterprise contact button to the contact page in the owner language', function (): void {
    withHostedBilling();

    config()->set('app.url', 'https://marketing.test');
    [$owner, $workspace] = billingPageOwner();
    $owner->forceFill(['locale' => 'fr'])->save();
    $workspace->forceFill(['plan' => Plan::Enterprise])->save();

    $this->get(Billing::getUrl(panel: 'app', tenant: $workspace))
        ->assertOk()
        ->assertSee('href="https://marketing.test/fr/contact"', false);
});

it('words the allowance reset date in the user language', function (): void {
    withHostedBilling();
    $this->travelTo('2026-11-10 10:00:00');

    [, $workspace] = billingPageOwner();

    AiCreditBalance::query()->updateOrCreate(['workspace_id' => $workspace->getKey()], [
        'credits_remaining' => 500,
        'credits_used' => 0,
        'purchased_credits' => 0,
        'period_starts_at' => now()->startOfMonth(),
        'period_ends_at' => CarbonImmutable::parse('2026-11-30 23:59:59'),
    ]);
    Locales::apply('de');

    livewire(Billing::class)->assertSee('Wird am 30. Nov 2026 zurückgesetzt');
});

it('titles the page in the user language', function (): void {
    withHostedBilling();
    billingPageOwner();
    Locales::apply('de');

    expect(livewire(Billing::class)->instance()->getTitle())->toBe('Abrechnung');
});

function planCardCheckoutOwner(): Workspace
{
    config()->set('cashier.secret', 'sk_test_fake');
    config()->set('services.stripe.prices.scale_monthly', 'price_scale_monthly_test');

    [, $workspace] = billingPageOwner();
    $workspace->forceFill(['plan' => Plan::Baseline, 'stripe_id' => 'cus_plan_card'])->save();

    return $workspace;
}

it('sends the owner from a plan card straight to Stripe checkout for the chosen plan and period', function (): void {
    withHostedBilling();

    $recorder = StripeRecorder::install();
    planCardCheckoutOwner();

    livewire(Billing::class)
        ->call('subscribe', 'scale', 'monthly')
        ->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_fake')
        ->assertNotNotified();

    expect($recorder->paramsFor('/checkout/sessions')['line_items'][0]['price'])->toBe('price_scale_monthly_test');
});

it('does not open checkout from a plan card for a member who cannot manage billing', function (): void {
    withHostedBilling();

    StripeRecorder::install();
    $workspace = planCardCheckoutOwner();
    $member = User::factory()->create();
    $workspace->users()->attach($member, ['role' => 'admin']);
    $this->actingAs($member);

    livewire(Billing::class)
        ->call('subscribe', 'scale', 'monthly')
        ->assertNoRedirect();
});

it('tells a trialing owner on the plan cards when the card is first charged', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    $workspace->forceFill(['hosted_free_grandfathered_at' => null, 'plan' => Plan::Baseline, 'trial_ends_at' => now()->addDays(9)])->save();

    livewire(Billing::class)
        ->assertViewHas('summary', fn (BillingSummary $summary): bool => $summary->plan === Plan::Pro->marketingLabel())
        ->assertSee(__('cloud::billing.upgrade.trial_notice', ['date' => now()->addDays(9)->isoFormat('ll')]));
});

function graceSubscriptionOwner(): Workspace
{
    config()->set('cashier.secret', 'sk_test_fake');
    config()->set('services.stripe.prices.pro_monthly', 'price_pro_monthly_test');

    [, $workspace] = billingPageOwner();
    $workspace->forceFill(['plan' => Plan::Pro, 'stripe_id' => 'cus_grace'])->save();
    $workspace->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_grace',
        'stripe_status' => 'active',
        'stripe_price' => 'price_pro_monthly_test',
        'quantity' => 1,
        'ends_at' => now()->addDays(12),
    ]);
    rememberRenewal('sub_grace', ['amount' => 3190, 'renews_at' => now()->addDays(12)->getTimestamp()]);

    return $workspace;
}

it('keeps a subscription set to cancel once the owner confirms its renewal terms', function (): void {
    withHostedBilling();

    $workspace = graceSubscriptionOwner();
    $recorder = StripeRecorder::install()->respondTo('/v1/subscriptions/sub_grace', ['id' => 'sub_grace', 'object' => 'subscription', 'status' => 'active', 'cancel_at_period_end' => false]);
    $renewal = now()->addDays(12)->isoFormat('ll');

    livewire(Billing::class)
        ->assertActionVisible('keepSubscription')
        ->assertActionExists('keepSubscription', fn (Action $action): bool => $action->getModalHeading() === __('cloud::billing.keep.heading', ['plan' => Plan::Pro->marketingLabel()])
            && str_contains((string) $action->getModalDescription(), $renewal)
            && str_contains((string) $action->getModalDescription(), '$31.90'))
        ->callAction('keepSubscription')
        ->assertNotified(__('cloud::billing.keep.kept', ['plan' => Plan::Pro->marketingLabel(), 'date' => $renewal]));

    $updates = $recorder->allParamsFor('POST /v1/subscriptions/sub_grace');

    expect($workspace->subscription()->refresh()->ends_at)->toBeNull()
        ->and($updates[0]['cancel_at_period_end'])->toBe('false')
        ->and(collect($updates)->pluck('metadata.kept_by_user_id')->filter()->first())->toBe((string) auth()->id());
});

it('opens the keep confirmation from the link in the deletion email', function (): void {
    withHostedBilling();

    graceSubscriptionOwner();

    livewire(Billing::class, ['defaultAction' => 'keepSubscription'])
        ->call('mountDefaultActions')
        ->assertMountedActionModalSee(__('cloud::billing.keep.heading', ['plan' => Plan::Pro->marketingLabel()]))
        ->assertMountedActionModalSee(__('cloud::billing.keep.dismiss'));
});

it('does not offer to keep a subscription to a member who cannot manage billing', function (): void {
    withHostedBilling();

    $workspace = graceSubscriptionOwner();
    $member = User::factory()->create();
    $workspace->users()->attach($member, ['role' => 'admin']);
    $this->actingAs($member);

    livewire(Billing::class)->assertActionHidden('keepSubscription');
});

it('does not offer to keep a subscription that is not set to cancel', function (): void {
    withHostedBilling();

    $workspace = graceSubscriptionOwner();
    $workspace->subscription()->update(['ends_at' => null]);

    livewire(Billing::class)->assertActionHidden('keepSubscription');
});

/** @param  array<string, mixed>  $overrides */
function rememberRenewal(string $stripeId, array $overrides = []): void
{
    Cache::forever(Renewal::cacheKey($stripeId), array_merge([
        'renews_at' => now()->addDays(20)->getTimestamp(),
        'amount' => 2900,
        'amount_due' => null,
        'currency' => 'usd',
        'card_brand' => 'visa',
        'card_last4' => '4242',
    ], $overrides));
}

function proPageSubscription(Workspace $workspace, string $status = 'active', array $attributes = []): void
{
    config()->set('services.stripe.prices.pro_monthly', 'price_pro_monthly_test');
    $workspace->forceFill(['plan' => Plan::Pro, 'stripe_id' => 'cus_summary'])->save();
    $workspace->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_summary',
        'stripe_status' => $status,
        'stripe_price' => 'price_pro_monthly_test',
        'quantity' => 1,
        ...$attributes,
    ]);
}

it('states the next charge and the card of an active subscription', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    proPageSubscription($workspace);
    rememberRenewal('sub_summary');

    livewire(Billing::class)
        ->assertSee(__('cloud::billing.status.active'))
        ->assertSee(__('cloud::billing.summary.renews', ['date' => now()->addDays(20)->isoFormat('ll'), 'amount' => '$29']))
        ->assertSee(__('cloud::billing.summary.card', ['brand' => 'Visa', 'last4' => '4242']));
});

it('asks Stripe for the next charge when none is remembered', function (): void {
    withHostedBilling();
    Queue::fake();

    [, $workspace] = billingPageOwner();
    proPageSubscription($workspace);

    livewire(Billing::class)->assertSee(__('cloud::billing.manage.auto_renews'));

    Queue::assertPushed(RefreshRenewal::class, fn (RefreshRenewal $job): bool => $job->stripeSubscriptionId === 'sub_summary');
});

it('states the first charge of a subscription still on its card trial', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    proPageSubscription($workspace, 'trialing', ['trial_ends_at' => now()->addDays(6)]);
    rememberRenewal('sub_summary', ['renews_at' => now()->addDays(6)->getTimestamp()]);

    livewire(Billing::class)
        ->assertSee(__('cloud::billing.status.trialing'))
        ->assertSee(__('cloud::billing.summary.first_charge', ['date' => now()->addDays(6)->isoFormat('ll'), 'amount' => '$29']));
});

it('says when a cancelling subscription ends and never calls it a trial', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    proPageSubscription($workspace, attributes: ['ends_at' => now()->addDays(12)]);
    $workspace->forceFill(['trial_ends_at' => now()->addDays(14)])->save();

    livewire(Billing::class)
        ->assertSee(__('cloud::billing.status.canceling'))
        ->assertSee(__('cloud::billing.summary.ends', ['date' => now()->addDays(12)->isoFormat('ll')]))
        ->assertDontSee(__('cloud::billing.trial.active_title'));
});

it('names the subscribed product when an admin removes the paid plan during cancellation grace', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    $endsAt = now()->addDays(12);
    proPageSubscription($workspace, attributes: ['ends_at' => $endsAt]);
    $workspace->forceFill(['plan' => Plan::Baseline, 'hosted_free_grandfathered_at' => null])->save();

    livewire(Billing::class)->assertSee(__('cloud::billing.manage.cancel_scheduled_body', [
        'plan' => Plan::Pro->marketingLabel(),
        'date' => $endsAt->isoFormat('ll'),
    ]));

    expect($workspace->refresh()->currentPlan())->toBeNull();
});

it('names a Scale subscription in cancellation grace after an admin removes the paid plan', function (): void {
    withHostedBilling();
    config()->set('services.stripe.prices.scale_monthly', 'price_scale_monthly_test');

    [, $workspace] = billingPageOwner();
    $workspace->forceFill(['plan' => Plan::Baseline, 'hosted_free_grandfathered_at' => null])->save();
    $workspace->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_scale_grace',
        'stripe_status' => 'active',
        'stripe_price' => 'price_scale_monthly_test',
        'quantity' => 1,
        'ends_at' => now()->addDays(12),
    ]);

    livewire(Billing::class)
        ->assertSeeHtml('>'.e(__('billing.plans.cloud_scale')).'</h2>')
        ->assertSee(__('cloud::billing.status.canceling'));
});

it('states what a past-due subscription owes', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    proPageSubscription($workspace, 'past_due');
    rememberRenewal('sub_summary', ['amount_due' => 2900]);

    livewire(Billing::class)
        ->assertSee(__('cloud::billing.status.past_due'))
        ->assertSee(__('cloud::billing.summary.payment_failed', ['amount' => '$29']));
});

it('names a subscriber\'s plan once, with its one manage action beside it', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    proPageSubscription($workspace);
    rememberRenewal('sub_summary');

    $html = livewire(Billing::class)
        ->assertDontSee(__('cloud::billing.manage.title', ['plan' => Plan::Pro->marketingLabel()]))
        ->assertSee(__('cloud::billing.manage.button'))
        ->html();

    expect(substr_count($html, 'wire:click="managePortal"'))->toBe(1);
});

it('leads the credits with what is available and states the monthly allowance in one line', function (): void {
    withHostedBilling();

    [, $workspace] = billingPageOwner();
    proPageSubscription($workspace);
    rememberRenewal('sub_summary');
    DB::table('paid_subscriptions')->insert(['stripe_id' => 'sub_summary', 'invoice_id' => 'in_paid', 'paid_at' => now()]);
    AiCreditBalance::query()->updateOrCreate(['workspace_id' => $workspace->getKey()], [
        'credits_remaining' => 2360,
        'credits_used' => 640,
        'purchased_credits' => 1000,
        'period_starts_at' => now()->subDays(10),
        'period_ends_at' => now()->addDays(20),
    ]);

    livewire(Billing::class)
        ->assertSeeInOrder(['2,360', __('cloud::billing.usage.available_label'), __('cloud::billing.usage.monthly_used', ['used' => '640', 'allowance' => '2,000'])])
        ->assertDontSeeHtml('>32%<');
});

it('offers every credit pack from one buy menu', function (): void {
    withHostedBilling();
    config()->set('services.stripe.credit_packs.small', ['price' => 'price_small_test', 'credits' => 1000]);
    config()->set('services.stripe.credit_packs.large', ['price' => 'price_large_test', 'credits' => 5000]);

    [, $workspace] = billingPageOwner();
    $workspace->forceFill(['plan' => Plan::Pro])->save();

    $html = livewire(Billing::class)
        ->assertSeeInOrder([__('cloud::billing.packs.buy_more'), __('cloud::billing.packs.buy', ['credits' => '1,000']), __('cloud::billing.packs.buy', ['credits' => '5,000'])])
        ->html();

    expect(substr_count($html, 'fi-dropdown-trigger'))->toBeGreaterThanOrEqual(1)
        ->and($html)->toContain("buyCredits('small')")
        ->and($html)->toContain("buyCredits('large')");
});

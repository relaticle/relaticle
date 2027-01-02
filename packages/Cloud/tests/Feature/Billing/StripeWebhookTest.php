<?php

declare(strict_types=1);

use App\Contracts\Entitlements;
use App\Enums\BillingStatus;
use App\Enums\DeletionReason;
use App\Enums\Notifications\NotificationReason;
use App\Enums\Plan;
use App\Enums\SubscriptionType;
use App\Livewire\App\AppDatabaseNotifications;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Cashier\Subscription;
use Livewire\Livewire;
use Relaticle\Chat\Models\AiCreditBalance;
use Relaticle\Chat\Models\AiCreditTransaction;
use Relaticle\Chat\Services\CreditService;
use Relaticle\Cloud\Admin\Actions\TransferWorkspaceBilling;
use Relaticle\Cloud\Analytics\Actions\RecordSubscriptionOutcome;
use Relaticle\Cloud\Analytics\Listeners\CaptureSubscriptionOutcome;
use Relaticle\Cloud\Analytics\Models\Acquisition;
use Relaticle\Cloud\Billing\Actions\ActivateManagedPlan;
use Relaticle\Cloud\Billing\Actions\CancelWithUnusedTimeRefund;
use Relaticle\Cloud\Billing\Actions\ExtendEndedTrial;
use Relaticle\Cloud\Billing\Actions\GrantPurchasedCredits;
use Relaticle\Cloud\Billing\Actions\NotifyWorkspaceOfPaymentFailure;
use Relaticle\Cloud\Billing\Actions\RevokeRefundedPackCredits;
use Relaticle\Cloud\Billing\Actions\StartProTrial;
use Relaticle\Cloud\Billing\Actions\SyncWorkspacePlanFromSubscription;
use Relaticle\Cloud\Billing\Commands\ReconcileSubscriptionPaymentsCommand;
use Relaticle\Cloud\Billing\Data\Renewal;
use Relaticle\Cloud\Billing\Filament\Billing;
use Relaticle\Cloud\Billing\Http\StripeWebhookController;
use Relaticle\Cloud\Billing\Jobs\RefreshRenewal;
use Relaticle\Cloud\Billing\Listeners\SyncPlanOnStripeSubscriptionChange;
use Relaticle\Cloud\Billing\Mail\ProEndedMail;
use Relaticle\Cloud\Billing\Notifications\ManagedInvoiceOverdueNotification;
use Relaticle\Cloud\Billing\Notifications\PaymentFailedNotification;
use Relaticle\SystemAdmin\Models\SystemAdministrator;
use Stripe\Exception\AuthenticationException;
use Stripe\Exception\InvalidRequestException;
use Tests\Helpers\StripeRecorder;

mutates(ReconcileSubscriptionPaymentsCommand::class);
mutates(SyncWorkspacePlanFromSubscription::class);
mutates(SyncPlanOnStripeSubscriptionChange::class);
mutates(GrantPurchasedCredits::class);
mutates(NotifyWorkspaceOfPaymentFailure::class);
mutates(ActivateManagedPlan::class);
mutates(CancelWithUnusedTimeRefund::class);
mutates(RefreshRenewal::class);
mutates(PaymentFailedNotification::class);
mutates(ManagedInvoiceOverdueNotification::class);
mutates(StripeWebhookController::class);
mutates(RevokeRefundedPackCredits::class);
mutates(RecordSubscriptionOutcome::class);
mutates(CaptureSubscriptionOutcome::class);

beforeEach(function (): void {
    config()->set('cashier.webhook.secret', 'whsec_test_secret');
    config()->set('cashier.secret', 'sk_test_fake');
    config()->set('services.stripe.prices.pro_monthly', 'price_pro_monthly_test');
    config()->set('services.stripe.prices.pro_yearly', 'price_pro_yearly_test');
});

afterEach(function (): void {
    StripeRecorder::uninstall();
});

/**
 * @param  array<string, mixed>  $payload
 * @param  array<string, mixed>|null  $stripeHolds
 */
function sendStripeWebhook(array $payload, string $secret = 'whsec_test_secret', ?array $stripeHolds = null, array $stripeAlsoAnswers = []): TestResponse
{
    if (($payload['type'] ?? null) === 'customer.subscription.updated') {
        $subscription = $stripeHolds ?? $payload['data']['object'];

        $recorder = StripeRecorder::install()->respondTo("/v1/subscriptions/{$subscription['id']}", $subscription);

        foreach ($stripeAlsoAnswers as $request => $body) {
            $recorder->respondTo($request, $body);
        }
    }

    if (($payload['type'] ?? null) === 'customer.subscription.deleted' && ! StripeRecorder::current() instanceof StripeRecorder) {
        StripeRecorder::install();
    }

    $body = json_encode($payload, JSON_THROW_ON_ERROR);
    $timestamp = time();
    $signature = hash_hmac('sha256', "{$timestamp}.{$body}", $secret);

    return test()->call('POST', '/stripe/webhook', [], [], [], [
        'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
        'CONTENT_TYPE' => 'application/json',
    ], $body);
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function stripeSubscriptionEvent(Workspace $workspace, string $event, array $overrides = []): array
{
    $price = $overrides['price'] ?? 'price_pro_monthly_test';

    $object = array_merge([
        'id' => 'sub_test_1',
        'object' => 'subscription',
        'customer' => $workspace->stripe_id,
        'status' => 'active',
        'cancel_at_period_end' => false,
        'current_period_end' => now()->addMonth()->getTimestamp(),
        'trial_end' => null,
        'ended_at' => null,
        'metadata' => ['type' => 'default'],
        'items' => [
            'object' => 'list',
            'data' => [
                [
                    'id' => 'si_test_1',
                    'object' => 'subscription_item',
                    'price' => [
                        'id' => $price,
                        'object' => 'price',
                        'product' => 'prod_pro_test',
                    ],
                    'quantity' => 1,
                ],
            ],
        ],
    ], $overrides);

    unset($object['price']);

    return [
        'id' => 'evt_'.Str::ulid(),
        'object' => 'event',
        'type' => "customer.subscription.{$event}",
        'data' => ['object' => $object],
    ];
}

function stripeBillingWorkspace(): Workspace
{
    /** @var Workspace $workspace */
    $workspace = User::factory()->withPersonalWorkspace()->create()->currentWorkspace;
    $workspace->forceFill(['stripe_id' => 'cus_'.Str::ulid()])->save();

    return $workspace;
}

it('keeps the workspace on the baseline while the subscription is incomplete', function (): void {
    $workspace = stripeBillingWorkspace();

    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'created', ['status' => 'incomplete']))->assertSuccessful();

    expect($workspace->refresh()->plan)->toBe(Plan::Baseline)
        ->and(Subscription::query()->where('stripe_id', 'sub_test_1')->exists())->toBeTrue();
});

it('activates Pro but grants the full allowance only once Stripe takes payment without signup analytics', function (): void {
    withHostedBilling();

    $workspace = stripeBillingWorkspace();

    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'created', ['status' => 'incomplete']))->assertSuccessful();
    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'updated'))->assertSuccessful();

    $balance = AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->sole();

    expect($workspace->refresh()->plan)->toBe(Plan::Pro)
        ->and($balance->credits_remaining)->toBe(Plan::trialCredits());

    $paid = paidDefaultSubscriptionEvent($workspace);
    Queue::fake([CallQueuedListener::class]);
    sendStripeWebhook($paid)->assertOk();
    expect($balance->refresh()->credits_remaining)->toBe(Plan::Pro->credits());

    resolve(CreditService::class)->reserveCredit($workspace);
    sendStripeWebhook($paid)->assertOk();
    expect($balance->refresh()->credits_remaining)->toBe(Plan::Pro->credits() - 1);
});

/** @return array<string, mixed> */
function paidDefaultSubscriptionEvent(Workspace $workspace): array
{
    return acquisitionPaidEvent($workspace, [
        'parent' => ['type' => 'subscription_details', 'subscription_details' => ['subscription' => 'sub_test_1']],
        'status_transitions' => ['paid_at' => now()->getTimestamp()],
    ]);
}

it('reconciles legacy balances without refilling paid accounts or losing purchased credits', function (bool $paid, int $expected): void {
    withHostedBilling();
    $workspace = stripeBillingWorkspace();
    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'created'))->assertOk();
    $balance = AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->sole();
    $balance->update(['credits_remaining' => 2030, 'credits_used' => 70, 'purchased_credits' => 100]);
    $invoice = paidDefaultSubscriptionEvent($workspace)['data']['object'];
    StripeRecorder::install()->respondTo('GET /v1/invoices', ['object' => 'list', 'has_more' => false, 'data' => [
        array_replace($invoice, ['amount_paid' => $paid ? 1900 : 0]),
    ]]);

    $this->artisan('billing:reconcile-subscription-payments')->assertSuccessful();
    expect($balance->refresh()->credits_remaining)->toBe(2030);
    $this->assertDatabaseCount('paid_subscriptions', 0);

    $this->artisan('billing:reconcile-subscription-payments --force')->assertSuccessful();
    $this->artisan('billing:reconcile-subscription-payments --force')->assertSuccessful();
    expect($balance->refresh()->credits_remaining)->toBe($expected)
        ->and($balance->purchased_credits)->toBe(100)
        ->and($balance->credits_used)->toBe(70)
        ->and(resolve(Entitlements::class)->hasPremiumAi($workspace->refresh()))->toBe($paid);
})->with([[true, 2030], [false, 330]]);

it('keeps complimentary Pro credits without counting a zero invoice as a payment', function (): void {
    withHostedBilling();
    $workspace = stripeBillingWorkspace();
    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'created'))->assertOk();
    $balance = AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->sole();
    $balance->update(['credits_remaining' => 1835, 'credits_used' => 165]);
    $invoice = paidDefaultSubscriptionEvent($workspace);
    $invoice['data']['object']['amount_paid'] = 0;
    StripeRecorder::install()->respondTo('GET /v1/invoices', ['object' => 'list', 'has_more' => false, 'data' => [$invoice['data']['object']]]);
    config()->set('services.stripe.complimentary_ai_subscriptions', ['sub_test_1']);

    sendStripeWebhook($invoice)->assertOk();
    $this->artisan('billing:reconcile-subscription-payments --force')->assertSuccessful();

    $this->assertDatabaseCount('paid_subscriptions', 0);
    $entitlements = resolve(Entitlements::class);
    expect($balance->refresh()->credits_remaining)->toBe(1835)
        ->and($entitlements->modelPlan($workspace->refresh()))->toBe(Plan::Pro)
        ->and($entitlements->creditAllowance($workspace))->toBe(2000);

    config()->set('services.stripe.complimentary_ai_subscriptions', ['sub_test_10']);
    $this->artisan('billing:reconcile-subscription-payments --force')->assertSuccessful();
    expect($entitlements->modelPlan($workspace))->toBe(Plan::Baseline)
        ->and($balance->refresh()->credits_remaining)->toBe(135);
});

it('prepares existing payers before the release without refilling their balances', function (string $status): void {
    withHostedBilling();
    $workspace = stripeBillingWorkspace();
    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'created', ['status' => $status]))->assertOk();
    $balance = AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->sole();
    $balance->update(['credits_remaining' => 1992, 'credits_used' => 8]);
    $paid = paidDefaultSubscriptionEvent($workspace)['data']['object'];
    StripeRecorder::install()->respondTo('GET /v1/invoices', ['object' => 'list', 'has_more' => false, 'data' => [$paid]]);

    $this->artisan('billing:reconcile-subscription-payments --prepare --force')->assertSuccessful();

    $this->assertDatabaseHas('paid_subscriptions', ['stripe_id' => 'sub_test_1', 'invoice_id' => $paid['id']]);
    expect(resolve(Entitlements::class)->modelPlan($workspace->refresh()))->toBe(Plan::Pro)
        ->and($balance->refresh()->credits_remaining)->toBe(1992);
})->with(['active', 'past_due']);

it('stops the release before capping an unrecognized active subscription', function (): void {
    withHostedBilling();
    $workspace = stripeBillingWorkspace();
    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'created'))->assertOk();
    $balance = AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->sole();
    $balance->update(['credits_remaining' => 1835, 'credits_used' => 165]);
    StripeRecorder::install();

    $this->artisan('billing:reconcile-subscription-payments --prepare --force')->assertFailed();

    config()->set('services.stripe', []);
    $exitCode = $this->artisan('billing:reconcile-subscription-payments --force')->run();
    expect($balance->refresh()->credits_remaining)->toBe(1835)
        ->and($exitCode)->toBe(1);

    config()->set('services.stripe.complimentary_ai_subscriptions', ['sub_test_1']);
    $this->artisan('billing:reconcile-subscription-payments --prepare --force')->assertSuccessful();

    $this->assertDatabaseCount('paid_subscriptions', 0);
    expect($balance->refresh()->credits_remaining)->toBe(1835);
});

it('leaves unpaid Stripe trials to the scheduled run and stops the release on a Stripe error', function (): void {
    withHostedBilling();
    Exceptions::fake();
    $workspace = stripeBillingWorkspace();
    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'created', ['status' => 'trialing', 'trial_end' => now()->addDay()->timestamp]))->assertOk();
    $balance = AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->sole();
    $balance->update(['credits_remaining' => 2000]);
    StripeRecorder::install();

    $this->artisan('billing:reconcile-subscription-payments --prepare --force')->assertSuccessful();
    expect($balance->refresh()->credits_remaining)->toBe(2000);

    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'updated', ['status' => 'past_due']))->assertOk();
    StripeRecorder::install()->respondTo('GET /v1/invoices', ['error' => ['type' => 'api_error', 'message' => 'Stripe refused']], 400);
    $this->artisan('billing:reconcile-subscription-payments --prepare --force')->assertFailed();
    Exceptions::assertReported(InvalidRequestException::class);
});

it('caps only the automatic grant when reconciling adjusted credits', function (): void {
    withHostedBilling();
    $workspace = stripeBillingWorkspace();
    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'created'))->assertOk();
    $balance = AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->sole();
    $balance->update(['credits_remaining' => 1930, 'credits_used' => 70]);
    $credits = resolve(CreditService::class);
    $admin = SystemAdministrator::factory()->create();
    $credits->adjust($workspace, 100, 'Support', $admin->getKey());
    $credits->adjust($workspace, -20, 'Correction', $admin->getKey());
    StripeRecorder::install()->respondTo('GET /v1/invoices', ['object' => 'list', 'has_more' => false, 'data' => []]);

    $this->artisan('billing:reconcile-subscription-payments --force')->assertSuccessful();
    expect($balance->refresh()->credits_remaining)->toBe(310);
});

it('preserves an administrator deduction when verifying a legacy paid balance', function (): void {
    withHostedBilling();
    $workspace = stripeBillingWorkspace();
    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'created'))->assertOk();
    $balance = AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->sole();
    $balance->update(['credits_remaining' => 1930, 'credits_used' => 70]);
    resolve(CreditService::class)->adjust($workspace, -20, 'Correction', SystemAdministrator::factory()->create()->getKey());
    $paid = paidDefaultSubscriptionEvent($workspace);
    StripeRecorder::install()->respondTo('GET /v1/invoices', ['object' => 'list', 'has_more' => false, 'data' => [$paid['data']['object']]]);

    $this->artisan('billing:reconcile-subscription-payments --force')->assertSuccessful();
    expect($balance->refresh()->credits_remaining)->toBe(1910);
});

it('reports a workspace Stripe refuses and still reconciles the rest', function (): void {
    withHostedBilling();
    Exceptions::fake();
    $failing = stripeBillingWorkspace();
    sendStripeWebhook(stripeSubscriptionEvent($failing, 'created', ['id' => 'sub_failing']))->assertOk();
    $workspace = stripeBillingWorkspace();
    $event = stripeSubscriptionEvent($workspace, 'created');
    $event['data']['object']['items']['data'][0]['id'] = 'si_second';
    sendStripeWebhook($event)->assertOk();
    $paid = paidDefaultSubscriptionEvent($workspace)['data']['object'];
    $unverifiable = array_replace_recursive($paid, ['id' => 'in_unverifiable', 'customer' => $failing->stripe_id, 'parent' => ['subscription_details' => ['subscription' => 'sub_failing']]]);
    unset($unverifiable['amount_paid_off_stripe']);
    StripeRecorder::install()
        ->respondTo('GET /v1/invoices/in_unverifiable', ['error' => ['type' => 'api_error', 'message' => 'Stripe refused']], 400)
        ->respondTo('GET /v1/invoices', ['object' => 'list', 'has_more' => false, 'data' => [$unverifiable, $paid]]);

    $this->artisan('billing:reconcile-subscription-payments --force')->assertSuccessful();

    Exceptions::assertReported(fn (InvalidRequestException $exception): bool => $exception->getMessage() === 'Stripe refused');
    expect(resolve(Entitlements::class)->hasPremiumAi($workspace->refresh()))->toBeTrue()
        ->and(resolve(Entitlements::class)->hasPremiumAi($failing->refresh()))->toBeFalse();
});

it('allocates only one unpaid budget across direct checkouts', function (): void {
    withHostedBilling();
    $workspace = stripeBillingWorkspace();
    $second = Workspace::factory()->create(['user_id' => $workspace->user_id, 'stripe_id' => 'cus_second']);
    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'created'))->assertOk();
    $event = stripeSubscriptionEvent($second, 'created', ['id' => 'sub_second']);
    $event['data']['object']['items']['data'][0]['id'] = 'si_second';
    sendStripeWebhook($event)->assertOk();

    expect(resolve(CreditService::class)->getBalance($workspace))->toBe(300)
        ->and(resolve(CreditService::class)->getBalance($second))->toBe(0);

    resolve(CreditService::class)->reserveCredit($workspace->refresh());
    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'deleted', ['status' => 'canceled', 'ended_at' => now()->timestamp]))->assertOk();
    expect(resolve(CreditService::class)->getBalance($workspace))->toBe(299);
});

it('recovers a missed invoice once without replaying a paid refill', function (): void {
    withHostedBilling();
    $workspace = stripeBillingWorkspace();
    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'created'))->assertOk();
    $paid = paidDefaultSubscriptionEvent($workspace);
    StripeRecorder::install()->respondTo('GET /v1/invoices', ['object' => 'list', 'has_more' => false, 'data' => [$paid['data']['object']]]);

    $this->artisan('billing:reconcile-subscription-payments --force')->assertSuccessful();
    resolve(CreditService::class)->reserveCredit($workspace->refresh());
    sendStripeWebhook($paid)->assertOk();
    expect(resolve(CreditService::class)->getBalance($workspace))->toBe(1999);
});

it('keeps spent credits when a workspace subscribes during its trial', function (): void {
    withHostedBilling();

    $workspace = stripeBillingWorkspace();
    resolve(StartProTrial::class)->execute($workspace->owner, $workspace);
    resolve(CreditService::class)->reserveCredit($workspace->refresh());

    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'created', [
        'status' => 'trialing',
        'trial_end' => $workspace->refresh()->trial_ends_at?->getTimestamp(),
    ]))->assertSuccessful();

    $balance = AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->sole();

    expect($workspace->refresh()->plan)->toBe(Plan::Pro)
        ->and($balance->credits_remaining)->toBe(Plan::trialCredits() - 1);
});

it('keeps the usage of a workspace that subscribed during its trial when the webhook is replayed', function (): void {
    withHostedBilling();
    test()->freezeSecond();

    $workspace = stripeBillingWorkspace();
    resolve(StartProTrial::class)->execute($workspace->owner, $workspace);

    $trialing = ['status' => 'trialing', 'trial_end' => $workspace->refresh()->trial_ends_at?->getTimestamp()];
    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'created', $trialing))->assertSuccessful();

    AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->update([
        'credits_remaining' => Plan::trialCredits() - 5,
        'credits_used' => 5,
    ]);

    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'updated', $trialing))->assertSuccessful();

    $balance = AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->sole();

    expect($balance->credits_remaining)->toBe(Plan::trialCredits() - 5)
        ->and($balance->credits_used)->toBe(5);
});

it('does not re-reset usage when the same webhook is replayed', function (): void {
    withHostedBilling();

    $workspace = stripeBillingWorkspace();

    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'created'))->assertSuccessful();
    sendStripeWebhook(paidDefaultSubscriptionEvent($workspace))->assertOk();

    AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->update([
        'credits_remaining' => Plan::Pro->credits() - 5,
        'credits_used' => 5,
    ]);

    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'updated'))->assertSuccessful();

    $balance = AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->sole();

    expect($workspace->refresh()->plan)->toBe(Plan::Pro)
        ->and($balance->credits_remaining)->toBe(Plan::Pro->credits() - 5)
        ->and($balance->credits_used)->toBe(5);
});

it('keeps Pro pricing when the subscription switches between pro prices', function (): void {
    $workspace = stripeBillingWorkspace();

    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'created'))->assertSuccessful();
    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'updated', ['price' => 'price_pro_yearly_test']))->assertSuccessful();

    expect($workspace->refresh()->plan)->toBe(Plan::Pro)
        ->and(Subscription::query()->where('stripe_id', 'sub_test_1')->value('stripe_price'))->toBe('price_pro_yearly_test');
});

it('carries spent credits across plan switches within one billing period', function (): void {
    withHostedBilling();
    config()->set('services.stripe.prices.scale_monthly', 'price_scale_monthly_test');
    $workspace = stripeBillingWorkspace();
    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'created'))->assertOk();
    sendStripeWebhook(paidDefaultSubscriptionEvent($workspace))->assertOk();
    $credits = resolve(CreditService::class);
    $credits->addPurchasedCredits($workspace->refresh(), 100, 'cs_pack_switch');
    AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->update(['credits_remaining' => 1600, 'credits_used' => 500]);

    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'updated', ['price' => 'price_scale_monthly_test']))->assertOk();
    expect($credits->getBalance($workspace))->toBe(4600);

    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'updated'))->assertOk();
    $balance = AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->sole();
    expect($balance->credits_remaining)->toBe(1600)
        ->and($balance->purchased_credits)->toBe(100)
        ->and($balance->credits_used)->toBe(500);

    $this->travel(32)->days();
    $this->artisan('chat:reset-credits')->assertSuccessful();
    expect($credits->getBalance($workspace))->toBe(2100);
});

it('mints no credits when a spent plan switches down and back up within one period', function (): void {
    withHostedBilling();
    config()->set('services.stripe.prices.scale_monthly', 'price_scale_monthly_test');
    $workspace = stripeBillingWorkspace();
    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'created', ['price' => 'price_scale_monthly_test']))->assertOk();
    sendStripeWebhook(paidDefaultSubscriptionEvent($workspace))->assertOk();
    $credits = resolve(CreditService::class);
    AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->update(['credits_remaining' => 0, 'credits_used' => Plan::Scale->credits()]);

    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'updated'))->assertOk();
    expect($credits->getBalance($workspace->refresh()))->toBe(0);

    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'updated', ['price' => 'price_scale_monthly_test']))->assertOk();
    expect($credits->getBalance($workspace->refresh()))->toBe(0);

    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'updated'))->assertOk();
    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'updated', ['price' => 'price_scale_monthly_test']))->assertOk();
    expect($credits->getBalance($workspace->refresh()))->toBe(0);
});

it('downgrades the workspace to the baseline when the subscription is deleted', function (): void {
    withHostedBilling();

    $workspace = stripeBillingWorkspace();

    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'created'))->assertSuccessful();
    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'deleted', [
        'status' => 'canceled',
        'ended_at' => now()->getTimestamp(),
    ]))->assertSuccessful();

    $balance = AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->sole();

    expect($workspace->refresh()->plan)->toBe(Plan::Baseline)
        ->and($balance->credits_remaining)->toBe(Plan::Baseline->credits());
});

it('cancels an inactivity countdown when a subscription activates and keeps an owner request', function (DeletionReason $reason, bool $cancelled): void {
    withHostedBilling();
    $workspace = stripeBillingWorkspace();
    $deletesAt = now()->addDays(14)->startOfSecond();
    $workspace->forceFill(['scheduled_deletion_at' => $deletesAt, 'deletion_reason' => $reason])->save();

    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'created'))->assertSuccessful();

    $workspace->refresh();

    expect($workspace->plan)->toBe(Plan::Pro)
        ->and($workspace->scheduled_deletion_at?->equalTo($deletesAt) ?? false)->toBe(! $cancelled)
        ->and($workspace->deletion_reason)->toBe($cancelled ? null : $reason);
})->with([
    'inactivity' => [DeletionReason::Inactivity, true],
    'requested' => [DeletionReason::Requested, false],
]);

it('keeps an inactivity countdown when a subscription that never charged is created', function (): void {
    $workspace = stripeBillingWorkspace();
    $deletesAt = now()->addDays(14)->startOfSecond();
    $workspace->forceFill(['scheduled_deletion_at' => $deletesAt, 'deletion_reason' => DeletionReason::Inactivity])->save();

    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'created', ['status' => 'incomplete']))->assertSuccessful();

    expect($workspace->refresh()->deletion_reason)->toBe(DeletionReason::Inactivity)
        ->and($workspace->scheduled_deletion_at?->equalTo($deletesAt))->toBeTrue();
});

it('emails the owner once when the subscription ends', function (): void {
    Mail::fake();
    $workspace = stripeBillingWorkspace();
    $deleted = stripeSubscriptionEvent($workspace, 'deleted', [
        'status' => 'canceled',
        'ended_at' => now()->getTimestamp(),
    ]);

    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'created'))->assertSuccessful();

    Mail::assertNotQueued(ProEndedMail::class);

    sendStripeWebhook($deleted)->assertSuccessful();
    sendStripeWebhook($deleted)->assertSuccessful();

    Mail::assertQueued(ProEndedMail::class, 1);
    Mail::assertQueued(ProEndedMail::class, fn (ProEndedMail $mail): bool => $mail->hasTo($workspace->owner->email)
        && $mail->status === BillingStatus::SubscriptionEnded);
});

it('sends no ended email when the subscription of a workspace scheduled for deletion ends', function (): void {
    Mail::fake();
    $workspace = stripeBillingWorkspace();
    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'created'))->assertSuccessful();
    $workspace->refresh()->forceFill(['scheduled_deletion_at' => now()->addDays(30)])->save();

    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'deleted', [
        'status' => 'canceled',
        'ended_at' => now()->getTimestamp(),
    ]))->assertSuccessful();

    Mail::assertNotQueued(ProEndedMail::class);
    expect($workspace->refresh()->plan)->toBe(Plan::Baseline);
});

it('sends no ended email when an Enterprise grant outlives the subscription', function (): void {
    Mail::fake();
    $workspace = stripeBillingWorkspace();
    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'created'))->assertSuccessful();
    $workspace->refresh()->forceFill(['plan' => Plan::Enterprise])->save();

    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'deleted', [
        'status' => 'canceled',
        'ended_at' => now()->getTimestamp(),
    ]))->assertSuccessful();

    Mail::assertNotQueued(ProEndedMail::class);
});

it('preserves a sysadmin-granted plan when an unrelated subscription ends', function (): void {
    withHostedBilling();

    $workspace = stripeBillingWorkspace();

    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'created'))->assertSuccessful();

    $workspace->refresh();
    $workspace->plan = Plan::Enterprise;
    $workspace->save();
    app(CreditService::class)->resetPeriod($workspace);

    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'deleted', [
        'status' => 'canceled',
        'ended_at' => now()->getTimestamp(),
    ]))->assertSuccessful();

    $balance = AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->sole();

    expect($workspace->refresh()->plan)->toBe(Plan::Enterprise)
        ->and($balance->credits_remaining)->toBe(Plan::Enterprise->credits());
});

it('preserves an Enterprise grant when an older Pro subscription sends an update', function (string $status): void {
    withHostedBilling();

    $workspace = stripeBillingWorkspace();
    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'created'))->assertSuccessful();
    $workspace->refresh()->forceFill(['plan' => Plan::Enterprise])->save();
    app(CreditService::class)->resetPeriod($workspace);

    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'updated', ['status' => $status]))->assertSuccessful();

    expect($workspace->refresh()->plan)->toBe(Plan::Enterprise);

    app(CreditService::class)->resetPeriod($workspace);

    expect(AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->sole()->credits_remaining)->toBe(10_000);
})->with(['active', 'past_due']);

it('maps a late subscription update to the price Stripe holds now', function (): void {
    $workspace = stripeBillingWorkspace();

    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'created', ['price' => 'price_pro_yearly_test']))->assertSuccessful();
    sendStripeWebhook(
        stripeSubscriptionEvent($workspace, 'updated', ['price' => 'price_pro_monthly_test']),
        stripeHolds: stripeSubscriptionEvent($workspace, 'updated', ['price' => 'price_pro_yearly_test'])['data']['object'],
    )->assertSuccessful();

    expect(Subscription::query()->where('stripe_id', 'sub_test_1')->value('stripe_price'))->toBe('price_pro_yearly_test')
        ->and($workspace->refresh()->plan)->toBe(Plan::Pro);
});

it('fails the webhook so Stripe retries when the latest subscription cannot be fetched', function (): void {
    $workspace = stripeBillingWorkspace();

    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'created'))->assertSuccessful();

    config()->set('cashier.secret', null);
    $payload = stripeSubscriptionEvent($workspace, 'updated', ['price' => 'price_pro_yearly_test']);
    $body = json_encode($payload, JSON_THROW_ON_ERROR);
    $timestamp = time();

    $this->withoutExceptionHandling();

    expect(fn () => $this->call('POST', '/stripe/webhook', [], [], [], [
        'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1=".hash_hmac('sha256', "{$timestamp}.{$body}", 'whsec_test_secret'),
        'CONTENT_TYPE' => 'application/json',
    ], $body))->toThrow(AuthenticationException::class);

    expect(Subscription::query()->where('stripe_id', 'sub_test_1')->value('stripe_price'))->toBe('price_pro_monthly_test');
});

it('preserves an Enterprise grant when an older Pro subscription cancels at period end', function (): void {
    $workspace = stripeBillingWorkspace();

    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'created'))->assertSuccessful();
    $workspace->forceFill(['plan' => Plan::Enterprise])->save();

    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'updated', ['cancel_at_period_end' => true]))->assertSuccessful();

    expect($workspace->refresh()->plan)->toBe(Plan::Enterprise);
});

it('leaves the plan untouched for a price that maps to no plan', function (): void {
    $workspace = stripeBillingWorkspace();

    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'created', ['price' => 'price_unknown']))->assertSuccessful();

    expect($workspace->refresh()->plan)->toBe(Plan::Baseline);
});

it('rejects a webhook with an invalid signature', function (): void {
    $workspace = stripeBillingWorkspace();

    $response = sendStripeWebhook(stripeSubscriptionEvent($workspace, 'created'), secret: 'whsec_wrong');

    expect($response->status())->toBeGreaterThanOrEqual(400)
        ->and(Subscription::query()->where('stripe_id', 'sub_test_1')->exists())->toBeFalse()
        ->and($workspace->refresh()->plan)->toBe(Plan::Baseline);
});

it('rejects an unsigned webhook when no webhook secret is configured', function (): void {
    config()->set('cashier.webhook.secret', null);

    $workspace = stripeBillingWorkspace();
    $body = json_encode(stripeSubscriptionEvent($workspace, 'created'), JSON_THROW_ON_ERROR);

    $response = test()->call('POST', '/stripe/webhook', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
    ], $body);

    expect($response->getStatusCode())->toBeGreaterThanOrEqual(400)
        ->and(Subscription::query()->where('stripe_id', 'sub_test_1')->exists())->toBeFalse()
        ->and($workspace->refresh()->plan)->toBe(Plan::Baseline);
});

it('does not consume the generic trial when a checkout is abandoned as incomplete', function (): void {
    $workspace = stripeBillingWorkspace();
    $trialEndsAt = now()->addDays(10)->startOfSecond();
    $workspace->forceFill(['plan' => Plan::Pro, 'trial_ends_at' => $trialEndsAt])->save();

    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'created', ['status' => 'incomplete']))->assertSuccessful();

    $workspace->refresh();

    expect($workspace->plan)->toBe(Plan::Pro)
        ->and($workspace->trial_ends_at?->timestamp)->toBe($trialEndsAt->timestamp)
        ->and($workspace->onGenericTrial())->toBeTrue();
});

it('keeps the generic trial when a managed subscription is created awaiting its first payment', function (): void {
    $workspace = stripeBillingWorkspace();
    $trialEndsAt = now()->addDays(10)->startOfSecond();
    $workspace->forceFill(['plan' => Plan::Pro, 'trial_ends_at' => $trialEndsAt])->save();

    config()->set('services.stripe.products.enterprise', 'prod_enterprise_test');
    $event = stripeSubscriptionEvent($workspace, 'created', [
        'price' => 'price_managed_inline_test',
        'metadata' => ['type' => 'managed_pending', 'workspace_id' => (string) $workspace->getKey()],
    ]);
    $event['data']['object']['items']['data'][0]['price']['product'] = Plan::Enterprise->stripeProduct();

    sendStripeWebhook($event)->assertSuccessful();

    $workspace->refresh();

    expect(Subscription::query()->where('stripe_id', 'sub_test_1')->sole()->type)->toBe('managed_pending')
        ->and($workspace->plan)->toBe(Plan::Pro)
        ->and($workspace->trial_ends_at?->timestamp)->toBe($trialEndsAt->timestamp);
});

it('never double-grants across a mid-trial conversion', function (): void {
    withHostedBilling();

    test()->travelTo(new DateTimeImmutable('2026-06-25 12:00:00', new DateTimeZone('UTC')));

    $workspace = stripeBillingWorkspace();
    app(StartProTrial::class)->execute($workspace->owner, $workspace);

    // Convert mid-trial. The plan is already Pro, so SyncWorkspacePlanFromSubscription
    // short-circuits: NO new grant at conversion, and the trial allowance keeps running.
    test()->travelTo(new DateTimeImmutable('2026-07-01 12:00:00', new DateTimeZone('UTC')));
    sendStripeWebhook(stripeSubscriptionEvent($workspace->refresh(), 'created'))->assertSuccessful();

    $grantsQuery = AiCreditTransaction::query()
        ->where('workspace_id', $workspace->getKey())
        ->where('metadata->action', 'reset_period');

    $balance = AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->sole();
    expect($balance->period_ends_at->toDateTimeString())->toBe('2026-07-09 12:00:00')
        ->and($grantsQuery->count())->toBe(1);

    // When the trial-shaped period lapses, the sweep re-anchors to the subscription.
    test()->travelTo(new DateTimeImmutable('2026-07-10 12:00:00', new DateTimeZone('UTC')));
    test()->artisan('chat:reset-credits')->assertSuccessful();

    $balance->refresh();
    expect($balance->period_starts_at->toDateTimeString())->toBe('2026-07-01 12:00:00')
        ->and($balance->period_ends_at->toDateTimeString())->toBe('2026-08-01 12:00:00')
        ->and($grantsQuery->count())->toBe(2); // trial start + first anniversary cycle, never a third
});

function extendedTrialWorkspaceWithSpentCredits(): Workspace
{
    $workspace = stripeBillingWorkspace();
    $workspace->forceFill(['plan' => Plan::Baseline, 'trial_ends_at' => null, 'pro_trial_used_at' => now()->subDays(20)])->save();

    /** @var User $owner */
    $owner = $workspace->owner;
    app(ExtendEndedTrial::class)->execute($owner, $workspace);
    AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->update(['credits_remaining' => 180, 'credits_used' => 120]);

    return $workspace->refresh();
}

it('keeps the extension balance frozen when the owner subscribes during the extension', function (): void {
    withHostedBilling();
    $workspace = extendedTrialWorkspaceWithSpentCredits();
    $extensionEndsAt = $workspace->trial_ends_at;
    $this->travel(2)->days();

    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'created', ['status' => 'trialing', 'trial_end' => $extensionEndsAt->getTimestamp()]))->assertSuccessful();

    $balance = fn (): AiCreditBalance => AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->sole();

    expect(resolve(Entitlements::class)->creditAllowance($workspace->refresh()))->toBe(Plan::Baseline->credits())
        ->and($balance()->credits_remaining)->toBe(180);

    $this->travelTo($extensionEndsAt->addHour());
    $this->artisan('chat:reset-credits')->assertSuccessful();

    expect($balance()->credits_remaining)->toBe(180);
    sendStripeWebhook(paidDefaultSubscriptionEvent($workspace))->assertOk();
    expect($balance()->credits_remaining)->toBe(Plan::Pro->credits());
});

it('releases the extension balance at once when a subscription bought during the extension charges immediately', function (): void {
    withHostedBilling();
    $workspace = extendedTrialWorkspaceWithSpentCredits();
    $this->travel(6)->days();

    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'created'))->assertSuccessful();
    sendStripeWebhook(paidDefaultSubscriptionEvent($workspace))->assertOk();

    $balance = AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->sole();

    expect(resolve(Entitlements::class)->creditAllowance($workspace->refresh()))->toBe(Plan::Pro->credits())
        ->and($balance->credits_remaining)->toBe(Plan::Pro->credits());
});

it('keeps the extension balance frozen until the first charge when Stripe extends a late trial past the extension', function (): void {
    withHostedBilling();
    $workspace = extendedTrialWorkspaceWithSpentCredits();
    $this->travel(6)->days();
    $firstChargeAt = now()->addHours(48)->addSeconds(10);

    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'created', ['status' => 'trialing', 'trial_end' => $firstChargeAt->getTimestamp()]))->assertSuccessful();

    $balance = fn (): AiCreditBalance => AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->sole();

    expect(resolve(Entitlements::class)->creditAllowance($workspace->refresh()))->toBe(Plan::Baseline->credits())
        ->and($balance()->credits_remaining)->toBe(180);

    $this->travelTo($firstChargeAt->subHour());
    $this->artisan('chat:reset-credits')->assertSuccessful();

    expect($balance()->credits_remaining)->toBe(180);

    $this->travelTo($firstChargeAt->addHour());
    sendStripeWebhook(paidDefaultSubscriptionEvent($workspace))->assertOk();
    $this->artisan('chat:reset-credits')->assertSuccessful();

    expect($balance()->credits_remaining)->toBe(Plan::Pro->credits());
});

it('requires payment on a trial subscription bought long after an extension ended', function (): void {
    withHostedBilling();
    $workspace = extendedTrialWorkspaceWithSpentCredits();
    $this->travel(60)->days();
    $workspace->forceFill(['plan' => Plan::Baseline, 'trial_ends_at' => null])->save();

    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'created', ['status' => 'trialing', 'trial_end' => now()->addDays(10)->getTimestamp()]))->assertSuccessful();

    expect(resolve(Entitlements::class)->creditAllowance($workspace->refresh()))->toBe(Plan::trialCredits());
    sendStripeWebhook(paidDefaultSubscriptionEvent($workspace))->assertOk();
    expect(resolve(Entitlements::class)->creditAllowance($workspace->refresh()))->toBe(Plan::Pro->credits());
});

it('keeps the extension balance frozen when the owner picks Scale during the extension', function (): void {
    withHostedBilling();
    config()->set('services.stripe.prices.scale_monthly', 'price_scale_monthly_test');
    $workspace = extendedTrialWorkspaceWithSpentCredits();
    $extensionEndsAt = $workspace->trial_ends_at;
    $this->travel(2)->days();

    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'created', ['price' => 'price_scale_monthly_test', 'status' => 'trialing', 'trial_end' => $extensionEndsAt->getTimestamp()]))->assertSuccessful();

    $balance = fn (): AiCreditBalance => AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->sole();

    expect($workspace->refresh()->plan)->toBe(Plan::Scale)
        ->and(resolve(Entitlements::class)->creditAllowance($workspace))->toBe(Plan::Baseline->credits())
        ->and($balance()->credits_remaining)->toBe(180);

    $this->travelTo($extensionEndsAt->addHour());
    sendStripeWebhook(paidDefaultSubscriptionEvent($workspace))->assertOk();
    $this->artisan('chat:reset-credits')->assertSuccessful();

    expect($balance()->credits_remaining)->toBe(Plan::Scale->credits());
});

/** @return array<string, mixed> */
function checkoutSessionCompletedEvent(Workspace $workspace, array $overrides = []): array
{
    return [
        'id' => 'evt_checkout_test',
        'type' => 'checkout.session.completed',
        'data' => ['object' => array_merge([
            'id' => 'cs_test_pack_1',
            'object' => 'checkout.session',
            'mode' => 'payment',
            'payment_status' => 'paid',
            'customer' => $workspace->stripe_id,
            'metadata' => [
                'team_id' => (string) $workspace->getKey(),
                'credit_pack_price' => 'price_credits_1k_test',
            ],
        ], $overrides)],
    ];
}

/** @return array<string, mixed> */
function checkoutSessionAsyncPaymentSucceededEvent(Workspace $workspace, array $overrides = []): array
{
    $event = checkoutSessionCompletedEvent($workspace, $overrides);
    $event['type'] = 'checkout.session.async_payment_succeeded';
    $event['data']['object']['payment_status'] = 'paid';

    return $event;
}

it('grants pack credits exactly once on checkout session completed', function (): void {
    config()->set('services.stripe.credit_packs.small', ['price' => 'price_credits_1k_test', 'credits' => 1000]);

    $workspace = stripeBillingWorkspace();

    sendStripeWebhook(checkoutSessionCompletedEvent($workspace))->assertOk();
    sendStripeWebhook(checkoutSessionCompletedEvent($workspace))->assertOk(); // replay

    $balance = AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->sole();
    expect($balance->purchased_credits)->toBe(1000);
});

it('grants nothing for an unpaid checkout session completed event', function (): void {
    config()->set('services.stripe.credit_packs.small', ['price' => 'price_credits_1k_test', 'credits' => 1000]);

    $workspace = stripeBillingWorkspace();

    sendStripeWebhook(checkoutSessionCompletedEvent($workspace, ['payment_status' => 'unpaid']))->assertOk();

    expect(AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->value('purchased_credits') ?? 0)->toBe(0);
});

it('grants pack credits once the delayed payment confirms asynchronously', function (): void {
    config()->set('services.stripe.credit_packs.small', ['price' => 'price_credits_1k_test', 'credits' => 1000]);

    $workspace = stripeBillingWorkspace();

    sendStripeWebhook(checkoutSessionAsyncPaymentSucceededEvent($workspace))->assertOk();

    $balance = AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->sole();
    expect($balance->purchased_credits)->toBe(1000);
});

it('grants exactly once when an unpaid checkout later confirms asynchronously', function (): void {
    config()->set('services.stripe.credit_packs.small', ['price' => 'price_credits_1k_test', 'credits' => 1000]);

    $workspace = stripeBillingWorkspace();

    sendStripeWebhook(checkoutSessionCompletedEvent($workspace, ['payment_status' => 'unpaid']))->assertOk();
    sendStripeWebhook(checkoutSessionAsyncPaymentSucceededEvent($workspace))->assertOk();
    sendStripeWebhook(checkoutSessionAsyncPaymentSucceededEvent($workspace))->assertOk(); // replay

    $balance = AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->sole();
    expect($balance->purchased_credits)->toBe(1000);

    $grantsQuery = AiCreditTransaction::query()
        ->where('workspace_id', $workspace->getKey())
        ->where('idempotency_key', 'pack-cs_test_pack_1');

    expect($grantsQuery->count())->toBe(1);
});

it('ignores subscription-mode checkout sessions', function (): void {
    config()->set('services.stripe.credit_packs.small', ['price' => 'price_credits_1k_test', 'credits' => 1000]);

    $workspace = stripeBillingWorkspace();

    sendStripeWebhook(checkoutSessionCompletedEvent($workspace, ['mode' => 'subscription']))->assertOk();

    expect(AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->value('purchased_credits') ?? 0)->toBe(0);
});

it('grants nothing when the session customer does not match the workspace', function (): void {
    config()->set('services.stripe.credit_packs.small', ['price' => 'price_credits_1k_test', 'credits' => 1000]);

    $workspace = stripeBillingWorkspace();

    sendStripeWebhook(checkoutSessionCompletedEvent($workspace, ['customer' => 'cus_attacker']))->assertOk();

    expect(AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->value('purchased_credits') ?? 0)->toBe(0);
});

it('grants nothing for an unknown pack price', function (): void {
    $workspace = stripeBillingWorkspace();

    sendStripeWebhook(checkoutSessionCompletedEvent($workspace, [
        'metadata' => ['team_id' => (string) $workspace->getKey(), 'credit_pack_price' => 'price_nonexistent'],
    ]))->assertOk();

    expect(AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->value('purchased_credits') ?? 0)->toBe(0);
});

it('logs and grants nothing when a payment-mode session is missing pack metadata', function (): void {
    config()->set('services.stripe.credit_packs.small', ['price' => 'price_credits_1k_test', 'credits' => 1000]);

    $workspace = stripeBillingWorkspace();

    Log::spy();

    // credit_pack_price is well-formed and configured; workspace_id is missing. This
    // must trip the metadata guard specifically, not the unknown-price branch
    // (which is never reached) or the customer-mismatch branch (which requires
    // a resolved workspace, and this metadata never resolves one).
    sendStripeWebhook(checkoutSessionCompletedEvent($workspace, [
        'metadata' => ['credit_pack_price' => 'price_credits_1k_test'],
    ]))->assertOk();

    expect(AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->value('purchased_credits') ?? 0)->toBe(0);

    Log::shouldHaveReceived('warning')
        ->once()
        ->withArgs(fn (string $message, array $context): bool => str_contains($message, 'missing or malformed metadata')
            && $context['session_id'] === 'cs_test_pack_1'
            && in_array('metadata.team_id', $context['missing_fields'], true)
            && ! in_array('metadata.credit_pack_price', $context['missing_fields'], true)
        );
});

/**
 * Shaped after a real event off the sandbox (API 2026-05-27.dahlia): that
 * version carries the subscription at parent.subscription_details and has no
 * top-level `subscription` key at all.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function invoicePaymentFailedEvent(Workspace $workspace, array $overrides = []): array
{
    return [
        'type' => 'invoice.payment_failed',
        'data' => [
            'object' => array_merge([
                'id' => 'in_'.Str::ulid(),
                'object' => 'invoice',
                'customer' => $workspace->stripe_id,
                'billing_reason' => 'subscription_cycle',
                'attempt_count' => 1,
                'parent' => [
                    'type' => 'subscription_details',
                    'subscription_details' => ['subscription' => 'sub_test_1'],
                ],
            ], $overrides),
        ],
    ];
}

it('notifies the workspace owner when a renewal charge fails', function (): void {
    $workspace = stripeBillingWorkspace();

    sendStripeWebhook(invoicePaymentFailedEvent($workspace))->assertOk();

    $notification = PaymentFailedNotification::present($workspace->owner->notifications()->sole());

    expect($notification->getTitle())->toContain(e($workspace->name))
        ->and($notification->getBody())->toBe(__('cloud::billing.payment_failed.notification_body'))
        ->and($notification->getActions()[0]->getUrl())->toBe(Billing::getUrl(panel: 'app', tenant: $workspace));
});

it('keeps a managed plan clear in an older subscription payment notification', function (Plan $plan): void {
    $workspace = stripeBillingWorkspace();
    $workspace->forceFill(['plan' => $plan])->save();

    sendStripeWebhook(invoicePaymentFailedEvent($workspace))->assertOk();

    $notification = PaymentFailedNotification::present($workspace->owner->notifications()->sole());

    expect($notification->getBody())->toContain('Your current plan is unchanged.')
        ->not->toContain('to keep Pro');
})->with([Plan::Enterprise]);

it('still reads an Enterprise payment notification stored under the earlier key', function (): void {
    $workspace = stripeBillingWorkspace();
    $workspace->forceFill(['plan' => Plan::Enterprise])->save();

    sendStripeWebhook(invoicePaymentFailedEvent($workspace))->assertOk();

    $row = $workspace->owner->notifications()->sole();
    $row->forceFill(['data' => collect($row->data)->except('managed')->put('enterprise', true)->all()])->save();

    expect(PaymentFailedNotification::present($row->fresh())->getBody())->toContain('Your current plan is unchanged.');
});

it('notifies once per invoice, not once per Stripe retry attempt', function (): void {
    $workspace = stripeBillingWorkspace();

    sendStripeWebhook(invoicePaymentFailedEvent($workspace, [
        'id' => 'in_test_retried',
        'attempt_count' => 1,
    ]))->assertOk();

    $workspace->owner->notifications()->sole()->markAsRead();

    foreach ([2, 3] as $attempt) {
        sendStripeWebhook(invoicePaymentFailedEvent($workspace, [
            'id' => 'in_test_retried',
            'attempt_count' => $attempt,
        ]))->assertOk();
    }

    expect($workspace->owner->notifications()->count())->toBe(1);
});

it('stores one account-level payment failure row for the owner', function (): void {
    $workspace = stripeBillingWorkspace();

    sendStripeWebhook(invoicePaymentFailedEvent($workspace))->assertOk();
    sendStripeWebhook(invoicePaymentFailedEvent($workspace))->assertOk();

    $owner = $workspace->owner;
    $row = $owner->notifications()->first();

    expect($owner->notifications()->count())->toBe(1)
        ->and($row->workspace_id)->toBeNull()
        ->and($row->data['workspace_id'])->toBe($workspace->getKey())
        ->and($row->reason)->toBe(NotificationReason::System);
});

it('shows a payment failure in the bell of every workspace its owner opens', function (): void {
    $owner = User::factory()->withPersonalWorkspace()->create();
    $current = $owner->currentWorkspace;
    $failing = Workspace::factory()->create([
        'user_id' => $owner->getKey(),
        'personal_workspace' => false,
        'name' => 'Failing Workspace',
        'stripe_id' => 'cus_'.Str::ulid(),
    ]);
    resolve(CurrentWorkspace::class)->set($current);

    sendStripeWebhook(invoicePaymentFailedEvent($failing))->assertOk();

    Livewire::actingAs($owner)->test(AppDatabaseNotifications::class)
        ->assertSee(__('cloud::billing.payment_failed.notification_title', ['workspace' => 'Failing Workspace']))
        ->assertSee(Billing::getUrl(panel: 'app', tenant: $failing), false)
        ->assertDontSee(Billing::getUrl(panel: 'app', tenant: $current), false);
});

it('offers no billing link once the failing workspace is gone', function (): void {
    $owner = User::factory()->withPersonalWorkspace()->create();
    $failing = Workspace::factory()->create([
        'user_id' => $owner->getKey(),
        'personal_workspace' => false,
        'stripe_id' => 'cus_'.Str::ulid(),
    ]);

    sendStripeWebhook(invoicePaymentFailedEvent($failing))->assertOk();
    $failing->delete();

    expect(PaymentFailedNotification::present($owner->notifications()->sole())->getActions())->toBe([]);
});

it('alarms on a plan change that failed to bill', function (): void {
    $workspace = stripeBillingWorkspace();

    sendStripeWebhook(invoicePaymentFailedEvent($workspace, [
        'billing_reason' => 'subscription_update',
    ]))->assertOk();

    expect($workspace->owner->notifications()->count())->toBe(1);
});

it('stays quiet when the very first subscription charge fails', function (): void {
    $workspace = stripeBillingWorkspace();

    sendStripeWebhook(invoicePaymentFailedEvent($workspace, [
        'billing_reason' => 'subscription_create',
    ]))->assertOk();

    expect($workspace->owner->notifications()->count())->toBe(0);
});

it('raises no subscription alarm for a one-off invoice', function (): void {
    $workspace = stripeBillingWorkspace();

    sendStripeWebhook(invoicePaymentFailedEvent($workspace, [
        'billing_reason' => 'manual',
        'parent' => null,
    ]))->assertOk();

    expect($workspace->owner->notifications()->count())->toBe(0);
});

it('notifies nobody for a customer that belongs to no workspace', function (): void {
    $workspace = stripeBillingWorkspace();

    sendStripeWebhook(invoicePaymentFailedEvent($workspace, ['customer' => 'cus_unknown']))->assertOk();

    expect($workspace->owner->notifications()->count())->toBe(0);
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function invoicePaidEvent(Workspace $workspace, array $overrides = []): array
{
    return [
        'id' => 'evt_'.Str::ulid(),
        'type' => 'invoice.paid',
        'data' => [
            'object' => array_merge([
                'id' => 'in_managed_1',
                'object' => 'invoice',
                'customer' => $workspace->stripe_id,
                'billing_reason' => 'subscription_create',
                'parent' => [
                    'type' => 'subscription_details',
                    'subscription_details' => ['subscription' => 'sub_managed_1'],
                ],
            ], $overrides),
        ],
    ];
}

function pendingManagedSubscription(Workspace $workspace, string $stripeId = 'sub_managed_1', string $type = 'managed_pending'): Subscription
{
    return $workspace->subscriptions()->create([
        'type' => $type,
        'stripe_id' => $stripeId,
        'stripe_status' => 'active',
        'stripe_price' => 'price_inline_'.$stripeId,
        'quantity' => 1,
    ]);
}

function proSubscriptionOn(Workspace $workspace, string $stripeId = 'sub_pro_1', string $status = 'active'): Subscription
{
    return $workspace->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => $stripeId,
        'stripe_status' => $status,
        'stripe_price' => 'price_pro_monthly_test',
        'quantity' => 1,
        'trial_ends_at' => $status === 'trialing' ? now()->addDays(5) : null,
    ]);
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function stripeManagedSubscriptionBody(Workspace $workspace, Plan $plan = Plan::Enterprise, string $id = 'sub_managed_1', array $overrides = []): array
{
    return array_merge([
        'id' => $id,
        'object' => 'subscription',
        'customer' => $workspace->stripe_id,
        'status' => 'active',
        'metadata' => ['workspace_id' => (string) $workspace->getKey(), 'type' => 'managed_pending'],
        'items' => [
            'object' => 'list',
            'data' => [[
                'id' => 'si_'.$id,
                'object' => 'subscription_item',
                'current_period_end' => now()->addYear()->getTimestamp(),
                'price' => [
                    'id' => 'price_inline_'.$id,
                    'object' => 'price',
                    'product' => $plan->stripeProduct(),
                    'unit_amount' => 70800,
                    'currency' => 'usd',
                ],
            ]],
        ],
    ], $overrides);
}

/**
 * @param  list<array<string, mixed>>|null  $lines
 * @return array<string, mixed>
 */
function stripePaidProInvoice(int $amountPaid, ?array $lines = null): array
{
    $period = [
        'start' => now()->subDays(15)->getTimestamp(),
        'end' => now()->addDays(15)->getTimestamp(),
    ];

    return [
        'object' => 'list',
        'has_more' => false,
        'data' => [[
            'id' => 'in_pro_1',
            'object' => 'invoice',
            'amount_paid' => $amountPaid,
            'lines' => [
                'object' => 'list',
                'data' => $lines ?? [
                    [
                        'period' => ['start' => now()->subDays(1)->getTimestamp(), 'end' => now()->addDays(1)->getTimestamp()],
                        'parent' => ['type' => 'subscription_item_details', 'subscription_item_details' => ['proration' => true]],
                    ],
                    [
                        'period' => $period,
                        'parent' => ['type' => 'subscription_item_details', 'subscription_item_details' => ['proration' => false]],
                    ],
                ],
            ],
        ]],
    ];
}

function stripeManagedSwitch(Workspace $workspace, int $amountPaid = 2400, Plan $plan = Plan::Enterprise, string $id = 'sub_managed_1'): StripeRecorder
{
    config()->set('services.stripe.products.enterprise', 'prod_enterprise_test');

    return StripeRecorder::install()
        ->respondTo("/v1/subscriptions/{$id}", stripeManagedSubscriptionBody($workspace, $plan, $id))
        ->respondTo('/v1/invoices/in_managed_1', [
            'id' => 'in_managed_1',
            'object' => 'invoice',
            'status_transitions' => ['paid_at' => now()->getTimestamp()],
        ])
        ->respondTo('POST /v1/invoices/create_preview', upcomingManagedInvoice(76464))
        ->respondTo('/v1/invoices', stripePaidProInvoice($amountPaid))
        ->respondTo('/v1/invoice_payments', [
            'object' => 'list',
            'has_more' => false,
            'data' => [['id' => 'inpay_1', 'object' => 'invoice_payment', 'payment' => ['type' => 'payment_intent', 'payment_intent' => 'pi_pro_1']]],
        ])
        ->respondTo('GET /v1/refunds', ['object' => 'list', 'has_more' => false, 'data' => []])
        ->respondTo('POST /v1/refunds', ['id' => 're_1', 'object' => 'refund', 'status' => 'succeeded']);
}

function resetRowsFor(Workspace $workspace): int
{
    return AiCreditTransaction::query()
        ->where('workspace_id', $workspace->getKey())
        ->get()
        ->filter(fn (AiCreditTransaction $transaction): bool => ($transaction->metadata['action'] ?? null) === 'reset_period')
        ->count();
}

function proWorkspaceAwaitingManagedPayment(): Workspace
{
    $workspace = stripeBillingWorkspace();
    $workspace->forceFill(['plan' => Plan::Pro])->save();
    proSubscriptionOn($workspace);
    pendingManagedSubscription($workspace);

    return $workspace;
}

it('switches a managed plan on when its first invoice is paid', function (): void {
    withHostedBilling();

    $workspace = stripeBillingWorkspace();
    pendingManagedSubscription($workspace);
    stripeManagedSwitch($workspace);

    sendStripeWebhook(invoicePaidEvent($workspace))->assertOk();

    $balance = AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->sole();

    expect(Subscription::query()->where('stripe_id', 'sub_managed_1')->sole()->type)->toBe(SubscriptionType::Managed->value)
        ->and($workspace->refresh()->plan)->toBe(Plan::Enterprise)
        ->and($balance->credits_remaining)->toBe(Plan::Enterprise->credits());
});

it('cancels an inactivity countdown when a managed plan is switched on', function (): void {
    withHostedBilling();

    $workspace = stripeBillingWorkspace();
    $workspace->forceFill(['scheduled_deletion_at' => now()->addDays(14), 'deletion_reason' => DeletionReason::Inactivity])->save();
    pendingManagedSubscription($workspace);
    stripeManagedSwitch($workspace);

    sendStripeWebhook(invoicePaidEvent($workspace))->assertOk();

    $workspace->refresh();

    expect($workspace->plan)->toBe(Plan::Enterprise)
        ->and($workspace->scheduled_deletion_at)->toBeNull()
        ->and($workspace->deletion_reason)->toBeNull();
});

it('keeps an owner-requested deletion when a managed plan is switched on', function (): void {
    withHostedBilling();

    $workspace = stripeBillingWorkspace();
    $deletesAt = now()->addDays(14)->startOfSecond();
    $workspace->forceFill(['scheduled_deletion_at' => $deletesAt, 'deletion_reason' => DeletionReason::Requested])->save();
    pendingManagedSubscription($workspace);
    stripeManagedSwitch($workspace);

    sendStripeWebhook(invoicePaidEvent($workspace))->assertOk();

    expect($workspace->refresh()->deletion_reason)->toBe(DeletionReason::Requested)
        ->and($workspace->scheduled_deletion_at?->equalTo($deletesAt))->toBeTrue();
});

it('marks the Stripe subscription as managed once it is paid', function (): void {
    $workspace = stripeBillingWorkspace();
    pendingManagedSubscription($workspace);
    $recorder = stripeManagedSwitch($workspace);

    sendStripeWebhook(invoicePaidEvent($workspace))->assertOk();

    expect($recorder->lastParamsFor('POST /v1/subscriptions/sub_managed_1'))->toBe(['metadata' => ['type' => 'managed']]);
});

it('cancels Pro and refunds its unused time when the managed invoice is paid', function (): void {
    $this->travelTo(now()->startOfSecond());

    $workspace = proWorkspaceAwaitingManagedPayment();
    $recorder = stripeManagedSwitch($workspace);
    $key = 'managed-switch-in_managed_1-sub_pro_1-in_pro_1';

    sendStripeWebhook(invoicePaidEvent($workspace))->assertOk();

    $proRow = Subscription::query()->where('stripe_id', 'sub_pro_1')->sole();

    expect($recorder->paramsFor('POST /v1/refunds'))->toBe([
        'payment_intent' => 'pi_pro_1',
        'amount' => 1200,
        'metadata' => ['switch_key' => $key],
    ])
        ->and($recorder->headersFor('POST /v1/refunds'))->toContain("Idempotency-Key: {$key}")
        ->and($recorder->paramsFor('DELETE /v1/subscriptions/sub_pro_1'))->toBe(['prorate' => 'false'])
        ->and($recorder->paramsFor('GET /v1/invoice_payments'))->toBe(['invoice' => 'in_pro_1', 'status' => 'paid'])
        ->and($proRow->stripe_status)->toBe('canceled')
        ->and($proRow->ended())->toBeTrue()
        ->and($workspace->refresh()->plan)->toBe(Plan::Enterprise);
});

it('switches a Pro trial with no refund', function (): void {
    $workspace = stripeBillingWorkspace();
    $workspace->forceFill(['plan' => Plan::Pro])->save();
    proSubscriptionOn($workspace, status: 'trialing');
    pendingManagedSubscription($workspace);
    $recorder = stripeManagedSwitch($workspace, amountPaid: 0);

    sendStripeWebhook(invoicePaidEvent($workspace))->assertOk();

    expect($recorder->countFor('POST /v1/refunds'))->toBe(0)
        ->and($recorder->countFor('DELETE /v1/subscriptions/sub_pro_1'))->toBe(1)
        ->and(Subscription::query()->where('stripe_id', 'sub_pro_1')->sole()->ended())->toBeTrue()
        ->and($workspace->refresh()->plan)->toBe(Plan::Enterprise);
});

it('grants nothing for a managed product subscription created outside Start managed plan', function (): void {
    $workspace = stripeBillingWorkspace();

    sendStripeWebhook(managedSubscriptionEvent($workspace, 'created', overrides: [
        'metadata' => ['workspace_id' => (string) $workspace->getKey()],
    ]))->assertSuccessful();

    expect($workspace->refresh()->plan)->toBe(Plan::Baseline)
        ->and(Subscription::query()->where('stripe_id', 'sub_managed_1')->sole()->type)->toBe('default');
});

it('ends the trial when the managed invoice is paid, so a cancelled managed plan does not stay on for free', function (): void {
    Mail::fake();
    $workspace = stripeBillingWorkspace();
    $workspace->forceFill(['plan' => Plan::Pro, 'trial_ends_at' => now()->addDays(10)])->save();
    managedSubscriptionOn($workspace, type: 'managed_pending');
    stripeManagedSwitch($workspace, amountPaid: 0);

    sendStripeWebhook(invoicePaidEvent($workspace))->assertOk();

    expect($workspace->refresh()->plan)->toBe(Plan::Enterprise)
        ->and($workspace->trial_ends_at)->toBeNull();

    sendStripeWebhook(managedSubscriptionEvent($workspace, 'deleted', overrides: [
        'status' => 'canceled',
        'ended_at' => now()->getTimestamp(),
    ]))->assertSuccessful();

    expect($workspace->refresh()->plan)->toBe(Plan::Baseline);
});

it('replaces an older managed subscription without ending the plan', function (): void {
    $this->travelTo(now()->startOfSecond());
    Mail::fake();

    $workspace = stripeBillingWorkspace();
    $workspace->forceFill(['plan' => Plan::Enterprise])->save();
    pendingManagedSubscription($workspace, 'sub_managed_old', 'managed');
    pendingManagedSubscription($workspace, 'sub_managed_new');
    $recorder = stripeManagedSwitch($workspace, plan: Plan::Enterprise, id: 'sub_managed_new');

    sendStripeWebhook(invoicePaidEvent($workspace, [
        'parent' => ['type' => 'subscription_details', 'subscription_details' => ['subscription' => 'sub_managed_new']],
    ]))->assertOk();

    expect($recorder->paramsFor('POST /v1/refunds'))->toMatchArray(['amount' => 1200])
        ->and($recorder->headersFor('POST /v1/refunds'))->toContain('Idempotency-Key: managed-switch-in_managed_1-sub_managed_old-in_pro_1')
        ->and(Subscription::query()->where('stripe_id', 'sub_managed_old')->sole()->ended())->toBeTrue()
        ->and(Subscription::query()->where('stripe_id', 'sub_managed_new')->sole()->type)->toBe(SubscriptionType::Managed->value)
        ->and($recorder->countFor('DELETE /v1/subscriptions/sub_managed_new'))->toBe(0)
        ->and($workspace->refresh()->plan)->toBe(Plan::Enterprise);

    Mail::assertNotQueued(ProEndedMail::class);
});

it('cancels an unpaid managed subscription when a newer managed invoice is paid', function (): void {
    $this->travelTo(now()->startOfSecond());

    $workspace = stripeBillingWorkspace();
    pendingManagedSubscription($workspace, 'sub_managed_old', 'managed')->forceFill(['stripe_status' => 'unpaid'])->save();
    pendingManagedSubscription($workspace, 'sub_managed_new');
    $recorder = stripeManagedSwitch($workspace, plan: Plan::Enterprise, id: 'sub_managed_new')
        ->respondTo('/v1/invoices', stripePaidProInvoice(70800, [[
            'period' => ['start' => now()->subYear()->subDays(30)->getTimestamp(), 'end' => now()->subDays(30)->getTimestamp()],
            'parent' => ['type' => 'subscription_item_details', 'subscription_item_details' => ['proration' => false]],
        ]]));

    sendStripeWebhook(invoicePaidEvent($workspace, [
        'parent' => ['type' => 'subscription_details', 'subscription_details' => ['subscription' => 'sub_managed_new']],
    ]))->assertOk();

    expect($recorder->countFor('DELETE /v1/subscriptions/sub_managed_old'))->toBe(1)
        ->and($recorder->countFor('POST /v1/refunds'))->toBe(0)
        ->and(Subscription::query()->where('stripe_id', 'sub_managed_old')->sole()->ended())->toBeTrue()
        ->and($workspace->refresh()->plan)->toBe(Plan::Enterprise);
});

it('voids the open invoice of a replaced subscription before cancelling it', function (): void {
    $this->travelTo(now()->startOfSecond());

    $workspace = stripeBillingWorkspace();
    pendingManagedSubscription($workspace, 'sub_managed_old', 'managed')->forceFill(['stripe_status' => 'unpaid'])->save();
    pendingManagedSubscription($workspace, 'sub_managed_new');
    $invoices = stripePaidProInvoice(70800, [[
        'period' => ['start' => now()->subYear()->subDays(30)->getTimestamp(), 'end' => now()->subDays(30)->getTimestamp()],
        'parent' => ['type' => 'subscription_item_details', 'subscription_item_details' => ['proration' => false]],
    ]]);
    $invoices['data'][] = ['id' => 'in_old_open', 'object' => 'invoice', 'status' => 'open', 'amount_paid' => 0];
    $recorder = stripeManagedSwitch($workspace, plan: Plan::Enterprise, id: 'sub_managed_new')
        ->respondTo('/v1/invoices/in_old_open/void', ['id' => 'in_old_open', 'object' => 'invoice', 'status' => 'void'])
        ->respondTo('/v1/invoices', $invoices);

    sendStripeWebhook(invoicePaidEvent($workspace, [
        'parent' => ['type' => 'subscription_details', 'subscription_details' => ['subscription' => 'sub_managed_new']],
    ]))->assertOk();

    $writes = collect($recorder->requests)
        ->filter(fn (array $request): bool => $request['method'] !== 'GET' && str_contains($request['url'], 'old'))
        ->map(fn (array $request): string => $request['method'].' '.Str::after($request['url'], 'api.stripe.com'))
        ->values()
        ->all();

    expect($writes)->toBe(['POST /v1/invoices/in_old_open/void', 'DELETE /v1/subscriptions/sub_managed_old'])
        ->and($workspace->refresh()->plan)->toBe(Plan::Enterprise);
});

it('replaces an older managed subscription for a workspace that once paid for Pro', function (): void {
    $this->travelTo(now()->startOfSecond());

    $workspace = stripeBillingWorkspace();
    $workspace->forceFill(['plan' => Plan::Enterprise])->save();
    proSubscriptionOn($workspace, status: 'canceled');
    pendingManagedSubscription($workspace, 'sub_managed_old', 'managed');
    pendingManagedSubscription($workspace, 'sub_managed_new');
    $recorder = stripeManagedSwitch($workspace, plan: Plan::Enterprise, id: 'sub_managed_new');

    sendStripeWebhook(invoicePaidEvent($workspace, [
        'parent' => ['type' => 'subscription_details', 'subscription_details' => ['subscription' => 'sub_managed_new']],
    ]))->assertOk();

    expect(Subscription::query()->where('stripe_id', 'sub_managed_old')->sole()->ended())->toBeTrue()
        ->and($recorder->countFor('DELETE /v1/subscriptions/sub_managed_old'))->toBe(1)
        ->and($workspace->refresh()->plan)->toBe(Plan::Enterprise);
});

it('grants nothing when a concurrent delivery switched the plan on first', function (): void {
    withHostedBilling();

    $workspace = proWorkspaceAwaitingManagedPayment();
    stripeManagedSwitch($workspace);

    Workspace::retrieved(function (Workspace $retrieved) use ($workspace): void {
        if ($retrieved->is($workspace) && DB::transactionLevel() > 1) {
            Subscription::query()->where('stripe_id', 'sub_managed_1')->update(['type' => SubscriptionType::Managed->value]);
        }
    });

    sendStripeWebhook(invoicePaidEvent($workspace))->assertOk();

    expect($workspace->refresh()->plan)->toBe(Plan::Pro)
        ->and(resetRowsFor($workspace))->toBe(0);
});

it('grants and refunds once when Stripe redelivers the paid invoice', function (): void {
    withHostedBilling();

    $this->travelTo(now()->startOfSecond());

    $workspace = proWorkspaceAwaitingManagedPayment();
    $recorder = stripeManagedSwitch($workspace);

    sendStripeWebhook(invoicePaidEvent($workspace))->assertOk();

    AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->update([
        'credits_remaining' => Plan::Enterprise->credits() - 5,
        'credits_used' => 5,
    ]);

    $recorder->respondTo('/v1/subscriptions/sub_managed_1', stripeManagedSubscriptionBody($workspace, overrides: [
        'metadata' => ['workspace_id' => (string) $workspace->getKey(), 'type' => 'managed'],
    ]));
    $afterFirstDelivery = count($recorder->requests);

    sendStripeWebhook(invoicePaidEvent($workspace))->assertOk();

    $balance = AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->sole();

    expect($recorder->writesSince($afterFirstDelivery))->toBe([])
        ->and($recorder->countFor('POST /v1/refunds'))->toBe(1)
        ->and($recorder->countFor('DELETE /v1/subscriptions/sub_pro_1'))->toBe(1)
        ->and(resetRowsFor($workspace))->toBe(1)
        ->and($balance->credits_used)->toBe(5)
        ->and($workspace->refresh()->plan)->toBe(Plan::Enterprise);
});

it('ignores a paid invoice that does not belong to a pending managed subscription', function (): void {
    $workspace = stripeBillingWorkspace();
    $workspace->forceFill(['plan' => Plan::Pro])->save();
    proSubscriptionOn($workspace);
    pendingManagedSubscription($workspace, 'sub_managed_paid', 'managed');
    $recorder = StripeRecorder::install();

    $proFirstInvoice = invoicePaidEvent($workspace, [
        'parent' => ['type' => 'subscription_details', 'subscription_details' => ['subscription' => 'sub_pro_1']],
    ]);
    $proRenewal = invoicePaidEvent($workspace, [
        'billing_reason' => 'subscription_cycle',
        'parent' => ['type' => 'subscription_details', 'subscription_details' => ['subscription' => 'sub_pro_1']],
    ]);
    $managedRenewal = invoicePaidEvent($workspace, [
        'billing_reason' => 'subscription_cycle',
        'parent' => ['type' => 'subscription_details', 'subscription_details' => ['subscription' => 'sub_managed_paid']],
    ]);
    $creditPack = invoicePaidEvent($workspace, ['parent' => null]);
    $unknownSubscription = invoicePaidEvent($workspace, [
        'parent' => ['type' => 'subscription_details', 'subscription_details' => ['subscription' => 'sub_unknown']],
    ]);

    foreach ([$proFirstInvoice, $proRenewal, $managedRenewal, $creditPack, $unknownSubscription] as $event) {
        sendStripeWebhook($event)->assertOk();
    }

    expect($workspace->refresh()->plan)->toBe(Plan::Pro)
        ->and($recorder->requests)->toBe([])
        ->and(Subscription::query()->where('stripe_id', 'sub_pro_1')->sole()->ended())->toBeFalse();
});

it('ignores a paid invoice whose customer is not the workspace\'s', function (): void {
    $workspace = stripeBillingWorkspace();
    pendingManagedSubscription($workspace);
    $recorder = StripeRecorder::install();

    Log::spy();
    Exceptions::fake();

    sendStripeWebhook(invoicePaidEvent($workspace, ['customer' => 'cus_someone_else']))->assertOk();

    Exceptions::assertReported(fn (UnexpectedValueException $exception): bool => str_contains($exception->getMessage(), 'in_managed_1')
        && str_contains($exception->getMessage(), 'customer'));

    expect($workspace->refresh()->plan)->toBe(Plan::Baseline)
        ->and(Subscription::query()->where('stripe_id', 'sub_managed_1')->sole()->type)->toBe(SubscriptionType::ManagedPending->value)
        ->and($recorder->requests)->toBe([]);

    Log::shouldHaveReceived('warning')
        ->once()
        ->withArgs(fn (string $message, array $context): bool => str_contains($message, 'customer mismatch')
            && $context['customer'] === 'cus_someone_else'
            && $context['invoice_id'] === 'in_managed_1');
});

it('grants nothing when the Stripe subscription names another workspace', function (): void {
    $workspace = stripeBillingWorkspace();
    pendingManagedSubscription($workspace);
    $recorder = stripeManagedSwitch($workspace);
    $recorder->respondTo('/v1/subscriptions/sub_managed_1', stripeManagedSubscriptionBody($workspace, overrides: [
        'metadata' => ['workspace_id' => 'someone-elses-workspace', 'type' => 'managed_pending'],
    ]));

    Log::spy();
    Exceptions::fake();

    sendStripeWebhook(invoicePaidEvent($workspace))->assertOk();

    Exceptions::assertReported(fn (UnexpectedValueException $exception): bool => str_contains($exception->getMessage(), 'workspace mismatch')
        && str_contains($exception->getMessage(), 'in_managed_1'));

    expect($workspace->refresh()->plan)->toBe(Plan::Baseline)
        ->and(Subscription::query()->where('stripe_id', 'sub_managed_1')->sole()->type)->toBe(SubscriptionType::ManagedPending->value)
        ->and($recorder->writesSince(0))->toBe([]);

    Log::shouldHaveReceived('warning')
        ->once()
        ->withArgs(fn (string $message): bool => str_contains($message, 'workspace mismatch'));
});

it('reports and grants nothing when the paid subscription is already canceled at Stripe', function (): void {
    Exceptions::fake();

    $workspace = proWorkspaceAwaitingManagedPayment();
    $recorder = stripeManagedSwitch($workspace);
    $recorder->respondTo('/v1/subscriptions/sub_managed_1', stripeManagedSubscriptionBody($workspace, overrides: ['status' => 'canceled']));

    sendStripeWebhook(invoicePaidEvent($workspace))->assertOk();

    Exceptions::assertReported(fn (UnexpectedValueException $exception): bool => str_contains($exception->getMessage(), 'in_managed_1')
        && str_contains($exception->getMessage(), 'canceled'));

    expect($workspace->refresh()->plan)->toBe(Plan::Pro)
        ->and(Subscription::query()->where('stripe_id', 'sub_managed_1')->sole()->type)->toBe(SubscriptionType::ManagedPending->value)
        ->and($recorder->writesSince(0))->toBe([]);
});

it('grants the plan and retries the switch refund when the refund call fails', function (): void {
    withHostedBilling();

    $this->travelTo(now()->startOfSecond());

    $workspace = proWorkspaceAwaitingManagedPayment();
    $recorder = stripeManagedSwitch($workspace)
        ->respondTo('POST /v1/refunds', ['error' => ['type' => 'api_error', 'message' => 'Stripe is down']], 500);

    sendStripeWebhook(invoicePaidEvent($workspace))->assertStatus(500);

    expect($workspace->refresh()->plan)->toBe(Plan::Enterprise)
        ->and(Subscription::query()->where('stripe_id', 'sub_managed_1')->sole()->type)->toBe(SubscriptionType::Managed->value)
        ->and(Subscription::query()->where('stripe_id', 'sub_pro_1')->sole()->ended())->toBeFalse()
        ->and($recorder->countFor('DELETE /v1/subscriptions/sub_pro_1'))->toBe(0);

    $this->travelTo(now()->addHour());
    $recorder->respondTo('POST /v1/refunds', ['id' => 're_1', 'object' => 'refund', 'status' => 'succeeded']);

    sendStripeWebhook(invoicePaidEvent($workspace))->assertOk();

    $attempts = $recorder->allParamsFor('POST /v1/refunds');

    expect($attempts)->toHaveCount(2)
        ->and($attempts[1])->toBe($attempts[0])
        ->and($attempts[1]['amount'])->toBe(1200)
        ->and(Subscription::query()->where('stripe_id', 'sub_pro_1')->sole()->ended())->toBeTrue()
        ->and(resetRowsFor($workspace))->toBe(1)
        ->and($workspace->refresh()->plan)->toBe(Plan::Enterprise);
});

it('refunds Pro once when its cancellation fails after the refund went through', function (): void {
    $this->travelTo(now()->startOfSecond());

    $workspace = proWorkspaceAwaitingManagedPayment();
    $recorder = stripeManagedSwitch($workspace)
        ->respondTo('DELETE /v1/subscriptions/sub_pro_1', ['error' => ['type' => 'api_error', 'message' => 'Stripe is down']], 500);

    sendStripeWebhook(invoicePaidEvent($workspace))->assertStatus(500);

    expect($workspace->refresh()->plan)->toBe(Plan::Enterprise)
        ->and(Subscription::query()->where('stripe_id', 'sub_pro_1')->sole()->ended())->toBeFalse();

    $key = 'managed-switch-in_managed_1-sub_pro_1-in_pro_1';

    $this->travelTo(now()->addHour());
    $recorder
        ->respondTo('GET /v1/refunds', [
            'object' => 'list',
            'has_more' => false,
            'data' => [['id' => 're_1', 'object' => 'refund', 'amount' => 1200, 'metadata' => ['switch_key' => $key]]],
        ])
        ->respondTo('DELETE /v1/subscriptions/sub_pro_1', ['id' => 'sub_pro_1', 'object' => 'subscription', 'status' => 'canceled']);

    sendStripeWebhook(invoicePaidEvent($workspace))->assertOk();

    expect($recorder->countFor('POST /v1/refunds'))->toBe(1)
        ->and(Subscription::query()->where('stripe_id', 'sub_pro_1')->sole()->ended())->toBeTrue()
        ->and($workspace->refresh()->plan)->toBe(Plan::Enterprise);
});

it('leaves a subscription started after the paid invoice alone when the invoice is redelivered', function (): void {
    $this->travelTo(now()->startOfSecond());

    $workspace = stripeBillingWorkspace();
    pendingManagedSubscription($workspace);
    $recorder = stripeManagedSwitch($workspace);

    sendStripeWebhook(invoicePaidEvent($workspace))->assertOk();

    $this->travelTo(now()->addHours(2));
    proSubscriptionOn($workspace, 'sub_pro_later');
    $recorder->respondTo('/v1/subscriptions/sub_managed_1', stripeManagedSubscriptionBody($workspace, overrides: [
        'metadata' => ['workspace_id' => (string) $workspace->getKey(), 'type' => 'managed'],
    ]));
    $afterFirstDelivery = count($recorder->requests);

    sendStripeWebhook(invoicePaidEvent($workspace))->assertOk();

    expect($recorder->writesSince($afterFirstDelivery))->toBe([])
        ->and(Subscription::query()->where('stripe_id', 'sub_pro_later')->sole()->ended())->toBeFalse();
});

it('cancels nothing on a redelivery once the managed subscription itself has ended', function (): void {
    $this->travelTo(now()->startOfSecond());

    $workspace = proWorkspaceAwaitingManagedPayment();
    $recorder = stripeManagedSwitch($workspace)
        ->respondTo('DELETE /v1/subscriptions/sub_pro_1', ['error' => ['type' => 'api_error', 'message' => 'Stripe is down']], 500);

    sendStripeWebhook(invoicePaidEvent($workspace))->assertStatus(500);

    Subscription::query()->where('stripe_id', 'sub_managed_1')->update(['stripe_status' => 'canceled', 'ends_at' => now()]);
    $recorder->respondTo('/v1/subscriptions/sub_managed_1', stripeManagedSubscriptionBody($workspace, overrides: [
        'metadata' => ['workspace_id' => (string) $workspace->getKey(), 'type' => 'managed'],
    ]));
    $afterFirstDelivery = count($recorder->requests);

    sendStripeWebhook(invoicePaidEvent($workspace))->assertOk();

    expect($recorder->writesSince($afterFirstDelivery))->toBe([])
        ->and(Subscription::query()->where('stripe_id', 'sub_pro_1')->sole()->ended())->toBeFalse();
});

it('skips the refund but still switches when Stripe cannot refund the Pro invoice for good', function (Closure $arrange): void {
    $this->travelTo(now()->startOfSecond());
    Exceptions::fake();

    $workspace = proWorkspaceAwaitingManagedPayment();
    $recorder = stripeManagedSwitch($workspace);
    $arrange($recorder);

    sendStripeWebhook(invoicePaidEvent($workspace))->assertOk();

    Exceptions::assertReported(fn (UnexpectedValueException $exception): bool => str_contains($exception->getMessage(), 'in_pro_1')
        && str_contains($exception->getMessage(), 'sub_pro_1')
        && str_contains($exception->getMessage(), (string) $workspace->getKey()));

    expect($recorder->countFor('DELETE /v1/subscriptions/sub_pro_1'))->toBe(1)
        ->and(Subscription::query()->where('stripe_id', 'sub_pro_1')->sole()->ended())->toBeTrue()
        ->and($workspace->refresh()->plan)->toBe(Plan::Enterprise);
})->with([
    'refund rejected' => [fn (StripeRecorder $recorder): StripeRecorder => $recorder->respondTo(
        'POST /v1/refunds',
        ['error' => ['type' => 'invalid_request_error', 'message' => 'Charge has already been refunded.']],
        400,
    )],
    'out of band payment' => [fn (StripeRecorder $recorder): StripeRecorder => $recorder->respondTo('/v1/invoice_payments', [
        'object' => 'list',
        'has_more' => false,
        'data' => [['id' => 'inpay_1', 'object' => 'invoice_payment', 'payment' => ['type' => 'out_of_band_payment']]],
    ])],
    'no subscription period' => [fn (StripeRecorder $recorder): StripeRecorder => $recorder->respondTo('/v1/invoices', stripePaidProInvoice(2400, lines: [
        [
            'period' => ['start' => now()->subDays(1)->getTimestamp(), 'end' => now()->addDays(1)->getTimestamp()],
            'parent' => ['type' => 'subscription_item_details', 'subscription_item_details' => ['proration' => true]],
        ],
    ]))],
]);

it('retries the switch when Stripe fails the refund for a passing reason', function (int $status, array|string $body): void {
    $this->travelTo(now()->startOfSecond());

    $workspace = proWorkspaceAwaitingManagedPayment();
    $recorder = stripeManagedSwitch($workspace)->respondTo('POST /v1/refunds', $body, $status);

    sendStripeWebhook(invoicePaidEvent($workspace))->assertStatus(500);

    expect($recorder->countFor('DELETE /v1/subscriptions/sub_pro_1'))->toBe(0)
        ->and(Subscription::query()->where('stripe_id', 'sub_pro_1')->sole()->ended())->toBeFalse();
})->with([
    'rate limited' => [429, ['error' => ['type' => 'invalid_request_error', 'code' => 'rate_limit', 'message' => 'Too many requests']]],
    'garbled response' => [200, 'not json'],
]);

it('cancels nothing on a retry once Stripe has canceled the managed subscription', function (): void {
    $this->travelTo(now()->startOfSecond());

    $workspace = proWorkspaceAwaitingManagedPayment();
    $recorder = stripeManagedSwitch($workspace)
        ->respondTo('DELETE /v1/subscriptions/sub_pro_1', ['error' => ['type' => 'api_error', 'message' => 'Stripe is down']], 500);

    sendStripeWebhook(invoicePaidEvent($workspace))->assertStatus(500);

    $recorder->respondTo('/v1/subscriptions/sub_managed_1', stripeManagedSubscriptionBody($workspace, overrides: [
        'status' => 'canceled',
        'metadata' => ['workspace_id' => (string) $workspace->getKey(), 'type' => 'managed'],
    ]));
    $afterFirstDelivery = count($recorder->requests);

    sendStripeWebhook(invoicePaidEvent($workspace))->assertOk();

    expect($recorder->writesSince($afterFirstDelivery))->toBe([])
        ->and(Subscription::query()->where('stripe_id', 'sub_pro_1')->sole()->ended())->toBeFalse();
});

it('remembers the renewal date and amount for the billing page', function (): void {
    $this->travelTo(now()->startOfSecond());

    $workspace = stripeBillingWorkspace();
    pendingManagedSubscription($workspace);
    stripeManagedSwitch($workspace);

    sendStripeWebhook(invoicePaidEvent($workspace))->assertOk();

    $renewsAt = stripeManagedSubscriptionBody($workspace)['items']['data'][0]['current_period_end'];

    expect(Cache::get(Renewal::cacheKey('sub_managed_1')))
        ->toMatchArray(['renews_at' => $renewsAt, 'amount' => 76464, 'currency' => 'usd']);
});

it('subscribes the Stripe endpoint to paid invoices', function (): void {
    expect(config('cashier.webhook.events'))->toContain('invoice.paid');
});

it('subscribes the Stripe endpoint to the failed-payment event', function (): void {
    expect(config('cashier.webhook.events'))->toContain('invoice.payment_failed');
});

it('subscribes the Stripe endpoint to every checkout event the controller handles', function (): void {
    // `cashier:webhook` provisions the endpoint from config('cashier.webhook.events').
    // A handler that isn't in that list never fires in production, however well
    // it is covered here; these tests POST to the route directly.
    $handled = collect((new ReflectionClass(StripeWebhookController::class))->getMethods(ReflectionMethod::IS_PROTECTED))
        ->map(fn (ReflectionMethod $method): string => $method->getName())
        ->filter(fn (string $name): bool => str_starts_with($name, 'handleCheckoutSession'))
        ->map(fn (string $name): string => Str::replaceFirst(
            'checkout_session_',
            'checkout.session.',
            Str::snake(Str::replaceFirst('handle', '', $name)),
        ))
        ->values()
        ->all();

    expect($handled)->toContain('checkout.session.completed', 'checkout.session.async_payment_succeeded')
        ->and(config('cashier.webhook.events'))->toContain(...$handled);
});

it('syncs later stripe events to the workspace that received a transferred subscription', function (): void {
    $owner = User::factory()->create();

    /** @var Workspace $source */
    $source = Workspace::factory()->create([
        'user_id' => $owner->getKey(),
        'plan' => Plan::Pro,
        'stripe_id' => 'cus_webhook_transfer',
    ]);

    /** @var Workspace $target */
    $target = Workspace::factory()->create([
        'user_id' => $owner->getKey(),
        'plan' => Plan::Baseline,
    ]);

    $source->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_webhook_transfer',
        'stripe_status' => 'active',
        'stripe_price' => 'price_pro_monthly_test',
        'quantity' => 1,
    ]);

    $admin = SystemAdministrator::factory()->create();
    app(TransferWorkspaceBilling::class)->execute($source, $target, (string) $admin->getKey());

    $payload = stripeSubscriptionEvent($target, 'updated', [
        'price' => 'price_pro_yearly_test',
    ]);
    $payload['data']['object']['id'] = 'sub_webhook_transfer';
    $payload['data']['object']['customer'] = 'cus_webhook_transfer';

    sendStripeWebhook($payload)->assertOk();

    expect(Subscription::query()->where('stripe_id', 'sub_webhook_transfer')->count())->toBe(1)
        ->and(Subscription::query()->where('stripe_id', 'sub_webhook_transfer')->sole()->workspace_id)->toBe($target->getKey())
        ->and($target->refresh()->plan)->toBe(Plan::Pro)
        ->and($source->refresh()->plan)->toBe(Plan::Baseline);
});

function managedSubscriptionOn(Workspace $workspace, Plan $plan = Plan::Enterprise, string $stripeId = 'sub_managed_1', string $type = 'managed', string $status = 'active'): Subscription
{
    config()->set('services.stripe.products.enterprise', 'prod_enterprise_test');

    $subscription = pendingManagedSubscription($workspace, $stripeId, $type);
    $subscription->forceFill(['stripe_status' => $status])->save();
    $subscription->items()->create([
        'stripe_id' => "si_{$stripeId}",
        'stripe_product' => $plan->stripeProduct(),
        'stripe_price' => $subscription->stripe_price,
        'quantity' => 1,
    ]);

    return $subscription;
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function managedSubscriptionEvent(Workspace $workspace, string $event, Plan $plan = Plan::Enterprise, string $stripeId = 'sub_managed_1', array $overrides = []): array
{
    config()->set('services.stripe.products.enterprise', 'prod_enterprise_test');

    $payload = stripeSubscriptionEvent($workspace, $event, array_merge([
        'id' => $stripeId,
        'price' => "price_inline_{$stripeId}",
        'metadata' => ['type' => 'managed', 'workspace_id' => (string) $workspace->getKey()],
    ], $overrides));

    $payload['data']['object']['items']['data'][0]['id'] = "si_{$stripeId}";
    $payload['data']['object']['items']['data'][0]['price']['product'] = $plan->stripeProduct();

    return $payload;
}

it('voids the open invoice of a managed subscription Stripe cancels, so it can no longer be paid', function (): void {
    Mail::fake();
    $workspace = stripeBillingWorkspace();
    $workspace->forceFill(['plan' => Plan::Enterprise])->save();
    managedSubscriptionOn($workspace);
    $stripe = StripeRecorder::install()
        ->respondTo('GET /v1/invoices', ['object' => 'list', 'has_more' => false, 'data' => [['id' => 'in_renewal', 'object' => 'invoice', 'status' => 'open']]]);

    sendStripeWebhook(managedSubscriptionEvent($workspace, 'deleted', overrides: [
        'status' => 'canceled',
        'ended_at' => now()->getTimestamp(),
    ]))->assertSuccessful();

    expect($stripe->countFor('POST /v1/invoices/in_renewal/void'))->toBe(1)
        ->and($workspace->refresh()->plan)->toBe(Plan::Baseline);
});

it('reports a renewal paid on a managed subscription that already ended', function (): void {
    Exceptions::fake();
    $workspace = stripeBillingWorkspace();
    managedSubscriptionOn($workspace, status: 'canceled')->forceFill(['ends_at' => now()->subDay()])->save();

    sendStripeWebhook(invoicePaidEvent($workspace, ['id' => 'in_late_renewal', 'billing_reason' => 'subscription_cycle']))->assertOk();

    Exceptions::assertReported(fn (UnexpectedValueException $exception): bool => str_contains($exception->getMessage(), 'in_late_renewal')
        && str_contains($exception->getMessage(), 'sub_managed_1')
        && str_contains($exception->getMessage(), (string) $workspace->getKey()));
    expect($workspace->refresh()->plan)->toBe(Plan::Baseline);
});

it('drops a lapsed Enterprise workspace to the baseline and tells the owner', function (): void {
    Mail::fake();
    withHostedBilling();
    $workspace = stripeBillingWorkspace();
    $workspace->forceFill(['plan' => Plan::Enterprise])->save();
    managedSubscriptionOn($workspace);

    expect(resolve(Entitlements::class)->allowsAccess($workspace->refresh()))->toBeTrue();

    sendStripeWebhook(managedSubscriptionEvent($workspace, 'deleted', overrides: [
        'status' => 'canceled',
        'ended_at' => now()->getTimestamp(),
    ]))->assertSuccessful();

    expect($workspace->refresh()->plan)->toBe(Plan::Baseline)
        ->and(resolve(Entitlements::class)->allowsAccess($workspace))->toBeFalse();

    Mail::assertQueued(ProEndedMail::class, 1);
    Mail::assertQueued(ProEndedMail::class, fn (ProEndedMail $mail): bool => $mail->hasTo($workspace->owner->email)
        && $mail->envelope()->subject === 'Your Enterprise plan has ended');
});

it('keeps a past-due Enterprise workspace on its plan', function (): void {
    Mail::fake();
    withHostedBilling();
    $workspace = stripeBillingWorkspace();
    $workspace->forceFill(['plan' => Plan::Enterprise])->save();
    managedSubscriptionOn($workspace);

    sendStripeWebhook(managedSubscriptionEvent($workspace, 'updated', overrides: ['status' => 'past_due']))->assertSuccessful();

    expect($workspace->refresh()->plan)->toBe(Plan::Enterprise)
        ->and(resolve(Entitlements::class)->allowsAccess($workspace))->toBeTrue();

    Mail::assertNotQueued(ProEndedMail::class);
});

it('leaves a hand-granted plan alone when an unpaid managed invoice is cancelled', function (): void {
    Mail::fake();
    $workspace = stripeBillingWorkspace();
    $workspace->forceFill(['plan' => Plan::Enterprise])->save();
    managedSubscriptionOn($workspace, Plan::Enterprise, type: 'managed_pending');

    sendStripeWebhook(managedSubscriptionEvent($workspace, 'deleted', Plan::Enterprise, overrides: [
        'status' => 'canceled',
        'ended_at' => now()->getTimestamp(),
        'metadata' => ['type' => 'managed_pending', 'workspace_id' => (string) $workspace->getKey()],
    ]))->assertSuccessful();

    expect($workspace->refresh()->plan)->toBe(Plan::Enterprise);

    Mail::assertNotQueued(ProEndedMail::class);
});

it('grants nothing when a subscription that is still unpaid reports an update', function (): void {
    $workspace = stripeBillingWorkspace();
    managedSubscriptionOn($workspace, Plan::Enterprise, type: 'managed_pending');

    sendStripeWebhook(managedSubscriptionEvent($workspace, 'updated', Plan::Enterprise, overrides: [
        'metadata' => ['type' => 'managed_pending', 'workspace_id' => (string) $workspace->getKey()],
    ]))->assertSuccessful();

    expect($workspace->refresh()->plan)->toBe(Plan::Baseline);
});

it('restores a managed plan when Stripe marks it unpaid and a payment later brings it back', function (): void {
    Mail::fake();
    withHostedBilling();
    $workspace = stripeBillingWorkspace();
    $workspace->forceFill(['plan' => Plan::Enterprise])->save();
    managedSubscriptionOn($workspace);

    sendStripeWebhook(managedSubscriptionEvent($workspace, 'updated', overrides: ['status' => 'unpaid']))->assertSuccessful();

    expect($workspace->refresh()->plan)->toBe(Plan::Baseline);

    sendStripeWebhook(managedSubscriptionEvent($workspace, 'updated', overrides: ['status' => 'active']))->assertSuccessful();

    expect($workspace->refresh()->plan)->toBe(Plan::Enterprise)
        ->and($workspace->aiCreditBalance->credits_remaining)->toBe(Plan::Enterprise->credits());
});

it('keeps a hand-granted Enterprise plan when a valid managed subscription reports an update', function (): void {
    $workspace = stripeBillingWorkspace();
    $workspace->forceFill(['plan' => Plan::Enterprise])->save();
    managedSubscriptionOn($workspace);

    sendStripeWebhook(managedSubscriptionEvent($workspace, 'updated'))->assertSuccessful();

    expect($workspace->refresh()->plan)->toBe(Plan::Enterprise);
});

it('does not end the plan when a replaced managed subscription is deleted', function (Plan $oldPlan, Plan $newPlan): void {
    $this->travelTo(now()->startOfSecond());
    Mail::fake();

    $workspace = stripeBillingWorkspace();
    $workspace->forceFill(['plan' => $oldPlan])->save();
    managedSubscriptionOn($workspace, $oldPlan, 'sub_managed_old');
    managedSubscriptionOn($workspace, $newPlan, 'sub_managed_new', 'managed_pending');
    stripeManagedSwitch($workspace, plan: $newPlan, id: 'sub_managed_new');

    sendStripeWebhook(invoicePaidEvent($workspace, [
        'parent' => ['type' => 'subscription_details', 'subscription_details' => ['subscription' => 'sub_managed_new']],
    ]))->assertOk();

    expect($workspace->refresh()->plan)->toBe($newPlan)
        ->and(Subscription::query()->where('stripe_id', 'sub_managed_old')->sole()->ended())->toBeTrue();

    sendStripeWebhook(managedSubscriptionEvent($workspace, 'deleted', $oldPlan, 'sub_managed_old', [
        'status' => 'canceled',
        'ended_at' => now()->getTimestamp(),
    ]))->assertSuccessful();

    expect($workspace->refresh()->plan)->toBe($newPlan);

    Mail::assertNotQueued(ProEndedMail::class);
})->with([
    'a new price' => [Plan::Enterprise, Plan::Enterprise],
]);

it('ends an Enterprise plan even when another workspace holds a valid managed subscription', function (): void {
    Mail::fake();
    $workspace = stripeBillingWorkspace();
    $workspace->forceFill(['plan' => Plan::Enterprise])->save();
    managedSubscriptionOn($workspace, stripeId: 'sub_managed_mine');

    $other = stripeBillingWorkspace();
    $other->forceFill(['plan' => Plan::Enterprise])->save();
    managedSubscriptionOn($other, stripeId: 'sub_managed_other');

    sendStripeWebhook(managedSubscriptionEvent($workspace, 'deleted', stripeId: 'sub_managed_mine', overrides: [
        'status' => 'canceled',
        'ended_at' => now()->getTimestamp(),
    ]))->assertSuccessful();

    expect($workspace->refresh()->plan)->toBe(Plan::Baseline)
        ->and($other->refresh()->plan)->toBe(Plan::Enterprise);

    Mail::assertQueued(ProEndedMail::class, 1);
    Mail::assertQueued(ProEndedMail::class, fn (ProEndedMail $mail): bool => $mail->hasTo($workspace->owner->email)
        && $mail->envelope()->subject === 'Your Enterprise plan has ended');
});

/** @return array<string, mixed> */
function managedBecamePastDueEvent(Workspace $workspace, Plan $plan = Plan::Enterprise): array
{
    $payload = managedSubscriptionEvent($workspace, 'updated', $plan, overrides: ['status' => 'past_due']);
    $payload['data']['previous_attributes'] = ['status' => 'active'];

    return $payload;
}

it('tells the owner once when a managed invoice becomes overdue', function (): void {
    $workspace = stripeBillingWorkspace();
    $workspace->forceFill(['plan' => Plan::Enterprise])->save();
    managedSubscriptionOn($workspace);

    sendStripeWebhook(managedBecamePastDueEvent($workspace))->assertSuccessful();
    sendStripeWebhook(managedBecamePastDueEvent($workspace))->assertSuccessful();

    $row = $workspace->owner->notifications()->sole();
    $notification = ManagedInvoiceOverdueNotification::present($row);

    expect($row->type)->toBe(ManagedInvoiceOverdueNotification::class)
        ->and($row->workspace_id)->toBeNull()
        ->and($row->reason)->toBe(NotificationReason::System)
        ->and($row->group_key)->toBe("managed-overdue:{$workspace->getKey()}")
        ->and($row->data)->toMatchArray(['workspace_id' => $workspace->getKey(), 'plan' => 'enterprise'])
        ->and($notification->getTitle())->toBe(__('cloud::billing.managed.overdue_title', ['plan' => 'Enterprise']))
        ->and($notification->getBody())->toContain('Pay it from '.__('cloud::billing.manage.button').'.')
        ->and($notification->getBody())->toContain(e($workspace->name))
        ->and($notification->getActions()[0]->getUrl())->toBe(Billing::getUrl(panel: 'app', tenant: $workspace));
});

it('stays quiet about an overdue invoice for a plan the workspace does not hold', function (string $type, Plan $held): void {
    $workspace = stripeBillingWorkspace();
    $workspace->forceFill(['plan' => $held])->save();
    managedSubscriptionOn($workspace, Plan::Enterprise, type: $type);

    $payload = managedBecamePastDueEvent($workspace);
    $payload['data']['object']['metadata']['type'] = $type;

    sendStripeWebhook($payload)->assertSuccessful();

    expect($workspace->owner->notifications()->count())->toBe(0);
})->with([
    'a first invoice still unpaid' => ['managed_pending', Plan::Enterprise],
    'a different plan' => ['managed', Plan::Pro],
]);

it('stays quiet when a managed subscription was already past due', function (): void {
    $workspace = stripeBillingWorkspace();
    $workspace->forceFill(['plan' => Plan::Enterprise])->save();
    managedSubscriptionOn($workspace, status: 'past_due');

    $payload = managedBecamePastDueEvent($workspace);
    $payload['data']['previous_attributes'] = ['status' => 'past_due'];

    sendStripeWebhook($payload)->assertSuccessful();

    expect($workspace->owner->notifications()->count())->toBe(0);
});

it('stays quiet about an update that does not change the status', function (): void {
    $workspace = stripeBillingWorkspace();
    $workspace->forceFill(['plan' => Plan::Enterprise])->save();
    managedSubscriptionOn($workspace, status: 'past_due');

    sendStripeWebhook(managedSubscriptionEvent($workspace, 'updated', overrides: ['status' => 'past_due']))->assertSuccessful();

    expect($workspace->owner->notifications()->count())->toBe(0);
});

it('remembers the renewal date and the total Stripe will invoice, tax included, when a managed subscription updates', function (): void {
    $workspace = stripeBillingWorkspace();
    $workspace->forceFill(['plan' => Plan::Enterprise])->save();
    managedSubscriptionOn($workspace);

    $payload = managedSubscriptionEvent($workspace, 'updated');
    $payload['data']['object']['items']['data'][0]['current_period_end'] = 1_800_000_000;

    sendStripeWebhook($payload, stripeAlsoAnswers: ['POST /v1/invoices/create_preview' => upcomingManagedInvoice(76464)])->assertSuccessful();

    expect(Cache::get(Renewal::cacheKey('sub_managed_1')))
        ->toMatchArray(['renews_at' => 1_800_000_000, 'amount' => 76464, 'currency' => 'usd']);
});

it('forgets the remembered renewal once Stripe no longer bills the managed subscription', function (): void {
    $workspace = stripeBillingWorkspace();
    $workspace->forceFill(['plan' => Plan::Enterprise])->save();
    managedSubscriptionOn($workspace);
    Cache::forever(Renewal::cacheKey('sub_managed_1'), ['renews_at' => 1_800_000_000, 'amount' => 70800, 'currency' => 'usd']);

    sendStripeWebhook(managedSubscriptionEvent($workspace, 'updated', overrides: ['status' => 'unpaid']))->assertSuccessful();

    expect(Cache::get(Renewal::cacheKey('sub_managed_1')))->toBeNull();
});

/** @return array<string, mixed> */
function upcomingManagedInvoice(int $total): array
{
    return ['object' => 'invoice', 'total' => $total, 'currency' => 'usd'];
}

it('remembers the renewal when a Pro subscription updates', function (): void {
    $workspace = stripeBillingWorkspace();
    proSubscriptionOn($workspace, 'sub_test_1');

    $payload = stripeSubscriptionEvent($workspace, 'updated');
    $payload['data']['object']['items']['data'][0]['current_period_end'] = 1_800_000_000;

    sendStripeWebhook($payload, stripeAlsoAnswers: ['POST /v1/invoices/create_preview' => upcomingManagedInvoice(2900)])->assertSuccessful();

    expect(Cache::get(Renewal::cacheKey('sub_test_1')))->toMatchArray(['renews_at' => 1_800_000_000, 'amount' => 2900, 'currency' => 'usd']);
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function proSubscriptionBody(Workspace $workspace, array $overrides = []): array
{
    return array_merge([
        'id' => 'sub_test_1',
        'object' => 'subscription',
        'customer' => ['id' => $workspace->stripe_id, 'object' => 'customer', 'invoice_settings' => ['default_payment_method' => null]],
        'status' => 'active',
        'cancel_at_period_end' => false,
        'cancel_at' => null,
        'default_payment_method' => ['id' => 'pm_sub', 'object' => 'payment_method', 'type' => 'card', 'card' => ['brand' => 'visa', 'last4' => '4242']],
        'latest_invoice' => ['id' => 'in_latest', 'object' => 'invoice', 'status' => 'paid', 'amount_due' => 2900, 'currency' => 'usd'],
        'items' => ['object' => 'list', 'data' => [['id' => 'si_test_1', 'object' => 'subscription_item', 'current_period_end' => 1_800_000_000]]],
    ], $overrides);
}

/** @param  array<string, mixed>  $subscription */
function refreshRenewalFrom(array $subscription, int $previewTotal = 2900): StripeRecorder
{
    $recorder = StripeRecorder::install()
        ->respondTo('GET /v1/subscriptions/sub_test_1', $subscription)
        ->respondTo('POST /v1/invoices/create_preview', upcomingManagedInvoice($previewTotal));

    (new RefreshRenewal('sub_test_1'))->handle();

    return $recorder;
}

it('remembers the next charge and the card a Pro subscription will be charged on', function (): void {
    refreshRenewalFrom(proSubscriptionBody(stripeBillingWorkspace()));

    expect(Cache::get(Renewal::cacheKey('sub_test_1')))->toBe([
        'renews_at' => 1_800_000_000,
        'amount' => 2900,
        'amount_due' => null,
        'currency' => 'usd',
        'card_brand' => 'visa',
        'card_last4' => '4242',
    ]);
});

it('reads the card from the customer when the subscription names none', function (): void {
    $workspace = stripeBillingWorkspace();

    refreshRenewalFrom(proSubscriptionBody($workspace, [
        'default_payment_method' => null,
        'customer' => ['id' => $workspace->stripe_id, 'object' => 'customer', 'invoice_settings' => ['default_payment_method' => ['id' => 'pm_customer', 'object' => 'payment_method', 'type' => 'card', 'card' => ['brand' => 'mastercard', 'last4' => '5555']]]],
    ]));

    expect(Cache::get(Renewal::cacheKey('sub_test_1')))->toMatchArray(['card_brand' => 'mastercard', 'card_last4' => '5555']);
});

it('prices a subscription set to cancel at what it would charge if kept', function (string $field, mixed $value): void {
    $recorder = refreshRenewalFrom(proSubscriptionBody(stripeBillingWorkspace(), [$field => $value]), previewTotal: 3190);

    expect(Cache::get(Renewal::cacheKey('sub_test_1')))->toMatchArray(['amount' => 3190])
        ->and($recorder->paramsFor('POST /v1/invoices/create_preview')['subscription_details'])->toBe(['cancel_at_period_end' => 'false']);
})->with([
    'cancel at period end' => ['cancel_at_period_end', true],
    'cancel at a date' => ['cancel_at', 1_800_000_000],
]);

it('remembers what a past-due subscription owes on its open invoice', function (): void {
    refreshRenewalFrom(proSubscriptionBody(stripeBillingWorkspace(), [
        'status' => 'past_due',
        'latest_invoice' => ['id' => 'in_open', 'object' => 'invoice', 'status' => 'open', 'amount_due' => 2900, 'currency' => 'usd'],
    ]));

    expect(Cache::get(Renewal::cacheKey('sub_test_1')))->toMatchArray(['amount_due' => 2900]);
});

function acquiredBillingWorkspace(Workspace $workspace): Acquisition
{
    return Acquisition::query()->create([
        'user_id' => $workspace->user_id,
        'workspace_id' => $workspace->getKey(),
        'source' => 'google',
        'landing' => 'pricing',
        'captured_at' => now()->subDays(40),
        'workspace_linked_at' => now()->subDays(40),
    ]);
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function acquisitionPaidEvent(Workspace $workspace, array $overrides = []): array
{
    return invoicePaidEvent($workspace, array_merge([
        'id' => 'in_acquisition',
        'status' => 'paid',
        'amount_paid' => 1900,
        'amount_paid_off_stripe' => 0,
        'status_transitions' => ['paid_at' => 1_800_000_000],
        'parent' => ['type' => 'subscription_details', 'subscription_details' => ['subscription' => 'sub_pro_1']],
    ], $overrides));
}

it('keeps the earliest paid invoice atomically across duplicate and out of order deliveries', function (): void {
    $workspace = stripeBillingWorkspace();
    $acquisition = acquiredBillingWorkspace($workspace);
    proSubscriptionOn($workspace);

    sendStripeWebhook(acquisitionPaidEvent($workspace))->assertOk();
    sendStripeWebhook(acquisitionPaidEvent($workspace))->assertOk();
    sendStripeWebhook(acquisitionPaidEvent($workspace, [
        'id' => 'in_earlier', 'status_transitions' => ['paid_at' => 1_799_000_000],
    ]))->assertOk();
    sendStripeWebhook(acquisitionPaidEvent($workspace))->assertOk();

    expect($acquisition->refresh()->first_paid_invoice_id)->toBe('in_earlier')
        ->and($acquisition->first_paid_at->getTimestamp())->toBe(1_799_000_000);
    $this->assertDatabaseCount('acquisitions', 1);
});

it('records a paid subscription before its local subscription created webhook arrives', function (): void {
    withHostedBilling();
    $workspace = stripeBillingWorkspace();
    $acquisition = acquiredBillingWorkspace($workspace);
    $body = stripeSubscriptionEvent($workspace, 'created', ['id' => 'sub_pro_1'])['data']['object'];
    $recorder = StripeRecorder::install()->respondTo('/v1/subscriptions/sub_pro_1', $body);

    sendStripeWebhook(acquisitionPaidEvent($workspace))->assertOk();

    expect($acquisition->refresh()->first_paid_invoice_id)->toBe('in_acquisition')
        ->and($recorder->countFor('GET /v1/subscriptions/sub_pro_1'))->toBe(1);
    $this->assertDatabaseMissing('subscriptions', ['stripe_id' => 'sub_pro_1']);

    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'created', ['id' => 'sub_pro_1']))->assertOk();
    $balance = AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->sole();
    expect($balance->credits_remaining)->toBe(Plan::Pro->credits());
});

it('does not transfer a paid allowance to an unpaid replacement subscription', function (): void {
    withHostedBilling();
    $workspace = stripeBillingWorkspace();
    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'created'))->assertOk();
    sendStripeWebhook(paidDefaultSubscriptionEvent($workspace))->assertOk();
    resolve(CreditService::class)->reserveCredit($workspace->refresh());

    $this->travel(1)->minute();
    $replacement = stripeSubscriptionEvent($workspace, 'created', ['id' => 'sub_replacement']);
    $replacement['data']['object']['items']['data'][0]['id'] = 'si_replacement';
    sendStripeWebhook($replacement)->assertOk();

    expect(resolve(Entitlements::class)->hasPremiumAi($workspace->refresh()))->toBeFalse()
        ->and(AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->sole()->credits_remaining)->toBe(Plan::trialCredits() - 1);
});

it('refuses an out of order invoice when Stripe associates the subscription with another customer', function (): void {
    $workspace = stripeBillingWorkspace();
    $acquisition = acquiredBillingWorkspace($workspace);
    $body = stripeSubscriptionEvent($workspace, 'created', ['id' => 'sub_pro_1', 'customer' => 'cus_other'])['data']['object'];
    StripeRecorder::install()->respondTo('/v1/subscriptions/sub_pro_1', $body);

    sendStripeWebhook(acquisitionPaidEvent($workspace))->assertOk();

    expect($acquisition->refresh()->first_paid_invoice_id)->toBeNull();
});

it('retries a paid conversion rather than losing it when subscription verification is unavailable', function (): void {
    $workspace = stripeBillingWorkspace();
    $acquisition = acquiredBillingWorkspace($workspace);
    $recorder = StripeRecorder::install()->respondTo('/v1/subscriptions/sub_pro_1', [
        'error' => ['type' => 'invalid_request_error', 'message' => 'Subscription unavailable'],
    ], 400);

    sendStripeWebhook(acquisitionPaidEvent($workspace))->assertStatus(500);
    expect($acquisition->refresh()->first_paid_invoice_id)->toBeNull();

    $recorder->respondTo('/v1/subscriptions/sub_pro_1', stripeSubscriptionEvent($workspace, 'created', ['id' => 'sub_pro_1'])['data']['object']);

    sendStripeWebhook(acquisitionPaidEvent($workspace))->assertOk();
    expect($acquisition->refresh()->first_paid_invoice_id)->toBe('in_acquisition');
});

it('counts no paid conversion for a nonqualifying invoice', function (array $overrides): void {
    $workspace = stripeBillingWorkspace();
    $acquisition = acquiredBillingWorkspace($workspace);
    proSubscriptionOn($workspace);

    sendStripeWebhook(acquisitionPaidEvent($workspace, $overrides))->assertOk();

    expect($acquisition->refresh()->first_paid_at)->toBeNull()
        ->and($acquisition->first_paid_invoice_id)->toBeNull();
    $this->assertDatabaseCount('paid_subscriptions', 0);
})->with([
    'zero dollar trial invoice' => [['amount_paid' => 0]],
    'negative payment' => [['amount_paid' => -1900]],
    'unpaid invoice' => [['status' => 'open']],
    'one off credit pack' => [['parent' => null, 'billing_reason' => 'manual']],
    'wrong customer' => [['customer' => 'cus_other']],
    'outside Stripe' => [['amount_paid_off_stripe' => 1900]],
    'marked paid out of band' => [['paid_out_of_band' => true]],
    'no provider payment timestamp' => [['status_transitions' => ['paid_at' => null]]],
]);

it('verifies off Stripe payment amounts when the webhook omits the includable field', function (int $offStripe, ?string $expected): void {
    $workspace = stripeBillingWorkspace();
    $acquisition = acquiredBillingWorkspace($workspace);
    proSubscriptionOn($workspace);
    $event = acquisitionPaidEvent($workspace);
    unset($event['data']['object']['amount_paid_off_stripe']);
    $recorder = StripeRecorder::install()->respondTo('/v1/invoices/in_acquisition', [
        'id' => 'in_acquisition', 'object' => 'invoice', 'amount_paid_off_stripe' => $offStripe,
    ]);

    sendStripeWebhook($event)->assertOk();

    expect($acquisition->refresh()->first_paid_invoice_id)->toBe($expected)
        ->and($recorder->paramsFor('GET /v1/invoices/in_acquisition'))->toBe(['expand' => ['amount_paid_off_stripe']]);
})->with([
    'Stripe collected payment' => [0, 'in_acquisition'],
    'manually recorded payment' => [1900, null],
]);

it('does not attribute another workspaces local subscription to the invoice customer', function (): void {
    $workspace = stripeBillingWorkspace();
    $acquisition = acquiredBillingWorkspace($workspace);
    proSubscriptionOn(stripeBillingWorkspace());

    sendStripeWebhook(acquisitionPaidEvent($workspace))->assertOk();

    expect($acquisition->refresh()->first_paid_at)->toBeNull();
});

it('does not fabricate acquisition rows for legacy paid subscribers', function (): void {
    $workspace = stripeBillingWorkspace();
    proSubscriptionOn($workspace);

    sendStripeWebhook(acquisitionPaidEvent($workspace))->assertOk();

    $this->assertDatabaseCount('acquisitions', 0);
});

it('records one first renewal failure using provider time without counting retries or plan changes', function (): void {
    $workspace = stripeBillingWorkspace();
    $acquisition = acquiredBillingWorkspace($workspace);
    proSubscriptionOn($workspace, 'sub_test_1');
    $acquisition->update(['first_paid_at' => now()->subMonth(), 'first_paid_invoice_id' => 'in_first']);
    $failedAt = now()->getTimestamp();
    $event = invoicePaymentFailedEvent($workspace, ['id' => 'in_failed']);
    $event['created'] = $failedAt;

    sendStripeWebhook($event)->assertOk();
    sendStripeWebhook($event)->assertOk();
    $event['data']['object']['attempt_count'] = 2;
    $event['created'] += 60;
    sendStripeWebhook($event)->assertOk();
    $event['data']['object'] = array_merge($event['data']['object'], ['id' => 'in_plan_change', 'attempt_count' => 1, 'billing_reason' => 'subscription_update']);
    sendStripeWebhook($event)->assertOk();

    expect($acquisition->refresh()->first_renewal_failed_invoice_id)->toBe('in_failed')
        ->and($acquisition->first_renewal_failed_at->getTimestamp())->toBe($failedAt);
});

it('does not record a failed first charge as a renewal failure', function (string $reason): void {
    $workspace = stripeBillingWorkspace();
    $acquisition = acquiredBillingWorkspace($workspace);
    proSubscriptionOn($workspace, 'sub_test_1');
    StripeRecorder::install();
    $event = invoicePaymentFailedEvent($workspace, ['billing_reason' => $reason]);
    $event['created'] = now()->getTimestamp();

    sendStripeWebhook($event)->assertOk();

    expect($acquisition->refresh()->first_renewal_failed_at)->toBeNull();
})->with(['subscription_create', 'subscription_cycle']);

it('does not mistake nonrenewal failures or retries for the first renewal failure', function (array $overrides): void {
    $workspace = stripeBillingWorkspace();
    $acquisition = acquiredBillingWorkspace($workspace);
    proSubscriptionOn($workspace, 'sub_test_1');
    $acquisition->update(['first_paid_at' => now()->subMonth(), 'first_paid_invoice_id' => 'in_first']);
    $event = invoicePaymentFailedEvent($workspace, $overrides);
    $event['created'] = now()->getTimestamp();

    sendStripeWebhook($event)->assertOk();

    expect($acquisition->refresh()->first_renewal_failed_at)->toBeNull()
        ->and($acquisition->first_renewal_failed_invoice_id)->toBeNull();
})->with([
    'plan change' => [['billing_reason' => 'subscription_update']],
    'first charge' => [['billing_reason' => 'subscription_create']],
    'one off credit pack' => [['parent' => null]],
    'automatic retry' => [['attempt_count' => 2]],
    'unknown customer' => [['customer' => 'cus_other']],
]);

it('recognizes a renewal when its prior positive payment webhook has not arrived yet', function (): void {
    $workspace = stripeBillingWorkspace();
    $acquisition = acquiredBillingWorkspace($workspace);
    proSubscriptionOn($workspace, 'sub_test_1');
    $paidAt = now()->subMonth()->getTimestamp();
    $priorInvoice = acquisitionPaidEvent($workspace, [
        'status_transitions' => ['paid_at' => $paidAt],
        'parent' => ['type' => 'subscription_details', 'subscription_details' => ['subscription' => 'sub_test_1']],
    ])['data']['object'];
    StripeRecorder::install()->respondTo('GET /v1/invoices', [
        'object' => 'list', 'has_more' => false, 'data' => [$priorInvoice],
    ]);
    $event = invoicePaymentFailedEvent($workspace, ['id' => 'in_failed']);
    $event['created'] = now()->getTimestamp();

    sendStripeWebhook($event)->assertOk();

    expect($acquisition->refresh()->first_paid_invoice_id)->toBe('in_acquisition')
        ->and($acquisition->first_paid_at->getTimestamp())->toBe($paidAt)
        ->and($acquisition->first_renewal_failed_invoice_id)->toBe('in_failed');
});

it('does not count a historic payment from before acquisition capture', function (): void {
    $workspace = stripeBillingWorkspace();
    $acquisition = acquiredBillingWorkspace($workspace);
    proSubscriptionOn($workspace);

    sendStripeWebhook(acquisitionPaidEvent($workspace, [
        'status_transitions' => ['paid_at' => now()->subDays(50)->getTimestamp()],
    ]))->assertOk();

    expect($acquisition->refresh()->first_paid_at)->toBeNull();
});

it('finishes payment history verification before remembering its earliest payment', function (): void {
    $this->travelTo(now()->startOfSecond());
    $workspace = stripeBillingWorkspace();
    $acquisition = acquiredBillingWorkspace($workspace);
    proSubscriptionOn($workspace, 'sub_test_1');
    $invoice = acquisitionPaidEvent($workspace, [
        'customer' => $workspace->stripe_id,
        'status_transitions' => ['paid_at' => now()->subDays(10)->getTimestamp()],
        'parent' => ['type' => 'subscription_details', 'subscription_details' => ['subscription' => 'sub_test_1']],
    ])['data']['object'];
    $earlier = array_replace($invoice, ['id' => 'in_earlier', 'status_transitions' => ['paid_at' => now()->subDays(30)->getTimestamp()]]);
    unset($earlier['amount_paid_off_stripe']);
    $recorder = StripeRecorder::install()
        ->respondTo('GET /v1/invoices/in_earlier', ['error' => ['type' => 'invalid_request_error', 'message' => 'Unavailable']], 400)
        ->respondTo('GET /v1/invoices', ['object' => 'list', 'has_more' => false, 'data' => [$invoice, $earlier]]);
    $event = invoicePaymentFailedEvent($workspace, ['id' => 'in_failed']);
    $event['created'] = now()->getTimestamp();

    sendStripeWebhook($event)->assertStatus(500);
    expect($acquisition->refresh()->first_paid_at)->toBeNull();

    $recorder->respondTo('GET /v1/invoices/in_earlier', ['id' => 'in_earlier', 'object' => 'invoice', 'amount_paid_off_stripe' => 0]);
    sendStripeWebhook($event)->assertOk();

    expect($acquisition->refresh()->first_paid_invoice_id)->toBe('in_earlier')
        ->and($acquisition->first_paid_at->getTimestamp())->toBe(now()->subDays(30)->getTimestamp())
        ->and($acquisition->first_renewal_failed_invoice_id)->toBe('in_failed');
});

it('uses Cashier subscription types regardless of invoice delivery order', function (array $metadata): void {
    $workspace = stripeBillingWorkspace();
    $acquisition = acquiredBillingWorkspace($workspace);
    $body = stripeSubscriptionEvent($workspace, 'created', ['id' => 'sub_pro_1', 'metadata' => $metadata])['data']['object'];
    StripeRecorder::install()->respondTo('/v1/subscriptions/sub_pro_1', $body);

    sendStripeWebhook(acquisitionPaidEvent($workspace))->assertOk();

    expect($acquisition->refresh()->first_paid_invoice_id)->toBe('in_acquisition');
})->with(['dashboard subscription' => [[]], 'legacy name metadata' => [['name' => 'default']]]);

it('notifies an acquired workspace of failed payment without waiting for analytics recovery', function (): void {
    $workspace = stripeBillingWorkspace();
    acquiredBillingWorkspace($workspace);
    proSubscriptionOn($workspace, 'sub_test_1');
    Queue::fake([CallQueuedListener::class]);
    StripeRecorder::install()->respondTo('GET /v1/invoices', [
        'error' => ['type' => 'invalid_request_error', 'message' => 'History unavailable'],
    ], 400);
    $event = invoicePaymentFailedEvent($workspace);
    $event['created'] = now()->getTimestamp();

    sendStripeWebhook($event)->assertOk();

    expect($workspace->owner->notifications()->sole()->type)->toBe(PaymentFailedNotification::class);
    Queue::assertPushed(CallQueuedListener::class);
});

function grantRefundablePack(?string $paymentIntent = 'pi_pack_1'): Workspace
{
    config()->set('services.stripe.credit_packs.small', ['price' => 'price_credits_1k_test', 'credits' => 1000]);

    $workspace = stripeBillingWorkspace();
    sendStripeWebhook(checkoutSessionCompletedEvent($workspace, ['payment_intent' => $paymentIntent]))->assertOk();

    return $workspace;
}

/** @return array<string, mixed> */
function packChargeRefundedEvent(Workspace $workspace, int $amountRefunded, array $overrides = []): array
{
    return [
        'id' => 'evt_'.Str::ulid(),
        'type' => 'charge.refunded',
        'data' => ['object' => array_merge([
            'id' => 'ch_pack_1',
            'object' => 'charge',
            'amount' => 1000,
            'amount_refunded' => $amountRefunded,
            'customer' => $workspace->stripe_id,
            'payment_intent' => 'pi_pack_1',
        ], $overrides)],
    ];
}

/** @return array<string, mixed> */
function packDisputeClosedEvent(string $status, int $amount = 962): array
{
    return [
        'id' => 'evt_'.Str::ulid(),
        'type' => 'charge.dispute.closed',
        'data' => ['object' => [
            'id' => 'dp_pack_1',
            'object' => 'dispute',
            'amount' => $amount,
            'charge' => 'ch_pack_1',
            'status' => $status,
        ]],
    ];
}

/** @return array{remaining: int, purchased: int} */
function packBalance(Workspace $workspace): array
{
    $balance = AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->sole();

    return ['remaining' => $balance->credits_remaining, 'purchased' => $balance->purchased_credits];
}

it('takes back a refunded credit pack', function (): void {
    $workspace = grantRefundablePack();
    $before = packBalance($workspace);

    sendStripeWebhook(packChargeRefundedEvent($workspace, 1000))->assertOk();

    expect(packBalance($workspace))->toBe(['remaining' => $before['remaining'] - 1000, 'purchased' => 0]);
});

it('takes back a partly refunded pack in proportion and only once per refund', function (): void {
    $workspace = grantRefundablePack();
    $before = packBalance($workspace);

    sendStripeWebhook(packChargeRefundedEvent($workspace, 250))->assertOk();
    sendStripeWebhook(packChargeRefundedEvent($workspace, 250))->assertOk();

    expect(packBalance($workspace))->toBe(['remaining' => $before['remaining'] - 250, 'purchased' => 750]);

    sendStripeWebhook(packChargeRefundedEvent($workspace, 1000))->assertOk();
    sendStripeWebhook(packChargeRefundedEvent($workspace, 250))->assertOk();

    expect(packBalance($workspace))->toBe(['remaining' => $before['remaining'] - 1000, 'purchased' => 0]);
});

it('writes off the credits a refunded pack already spent instead of going below zero', function (): void {
    $workspace = grantRefundablePack();
    AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->update(['credits_remaining' => 300, 'purchased_credits' => 300]);

    sendStripeWebhook(packChargeRefundedEvent($workspace, 1000))->assertOk();

    $revocation = AiCreditTransaction::query()->where('workspace_id', $workspace->getKey())->where('metadata->charge_id', 'ch_pack_1')->sole();

    expect(packBalance($workspace))->toBe(['remaining' => 0, 'purchased' => 0])
        ->and($revocation->credits_charged)->toBe(300)
        ->and($revocation->metadata['owed'])->toBe(1000);
});

it('takes back a pack bought before grants recorded their payment', function (): void {
    $workspace = grantRefundablePack(paymentIntent: null);
    $before = packBalance($workspace);

    StripeRecorder::install()->respondTo('GET /v1/checkout/sessions', ['object' => 'list', 'has_more' => false, 'data' => [['id' => 'cs_test_pack_1', 'object' => 'checkout.session']]]);

    sendStripeWebhook(packChargeRefundedEvent($workspace, 1000))->assertOk();

    expect(packBalance($workspace))->toBe(['remaining' => $before['remaining'] - 1000, 'purchased' => 0]);
});

it('leaves credits alone when the refunded charge paid for no pack', function (): void {
    $workspace = grantRefundablePack();
    $before = packBalance($workspace);

    StripeRecorder::install()->respondTo('GET /v1/checkout/sessions', ['object' => 'list', 'has_more' => false, 'data' => []]);

    sendStripeWebhook(packChargeRefundedEvent($workspace, 1000, ['id' => 'ch_subscription', 'payment_intent' => 'pi_subscription']))->assertOk();

    expect(packBalance($workspace))->toBe($before);
});

it('leaves credits alone when the refunded charge belongs to another customer', function (): void {
    $workspace = grantRefundablePack();
    $before = packBalance($workspace);

    sendStripeWebhook(packChargeRefundedEvent($workspace, 1000, ['customer' => 'cus_someone_else']))->assertOk();

    expect(packBalance($workspace))->toBe($before);
});

it('takes back the whole pack when its dispute is lost for a different amount', function (): void {
    $workspace = grantRefundablePack();
    $before = packBalance($workspace);

    StripeRecorder::install()->respondTo('GET /v1/charges/ch_pack_1', packChargeRefundedEvent($workspace, 0)['data']['object']);

    sendStripeWebhook(packDisputeClosedEvent('lost'))->assertOk();

    expect(packBalance($workspace))->toBe(['remaining' => $before['remaining'] - 1000, 'purchased' => 0]);
});

it('keeps the credits of a pack whose dispute was won', function (): void {
    $workspace = grantRefundablePack();
    $before = packBalance($workspace);

    $recorder = StripeRecorder::install();

    sendStripeWebhook(packDisputeClosedEvent('won'))->assertOk();

    expect(packBalance($workspace))->toBe($before)
        ->and($recorder->countFor('/v1/charges'))->toBe(0);
});

function lapseRenewalToPastDue(): Workspace
{
    test()->travelTo(new DateTimeImmutable('2026-06-01 12:00:00', new DateTimeZone('UTC')));

    $workspace = stripeBillingWorkspace();
    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'created'))->assertSuccessful();
    sendStripeWebhook(paidDefaultSubscriptionEvent($workspace))->assertOk();

    test()->travelTo(new DateTimeImmutable('2026-07-01 12:30:00', new DateTimeZone('UTC')));
    sendStripeWebhook(stripeSubscriptionEvent($workspace->refresh(), 'updated', ['status' => 'past_due']))->assertSuccessful();
    test()->artisan('chat:reset-credits')->assertSuccessful();

    return $workspace->refresh();
}

it('refills the plan allowance when a past-due renewal is paid', function (): void {
    withHostedBilling();

    $workspace = lapseRenewalToPastDue();
    expect(AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->value('credits_remaining'))->toBe(Plan::Baseline->credits());

    test()->travelTo(new DateTimeImmutable('2026-07-04 09:00:00', new DateTimeZone('UTC')));
    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'updated', ['status' => 'active']))->assertSuccessful();

    $balance = AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->sole();
    expect($balance->credits_remaining)->toBe(Plan::Pro->credits())
        ->and($balance->credits_used)->toBe(0)
        ->and($balance->period_ends_at->toDateTimeString())->toBe('2026-08-01 12:00:00');
});

it('refills a recovered renewal once, however often Stripe repeats the event', function (): void {
    withHostedBilling();

    $workspace = lapseRenewalToPastDue();
    test()->travelTo(new DateTimeImmutable('2026-07-04 09:00:00', new DateTimeZone('UTC')));
    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'updated', ['status' => 'active']))->assertSuccessful();
    AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->update(['credits_remaining' => 1500, 'credits_used' => 500]);

    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'updated', ['status' => 'active']))->assertSuccessful();

    $balance = AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->sole();
    expect([$balance->credits_remaining, $balance->credits_used])->toBe([1500, 500]);
});

it('keeps the Free refill while the renewal is still past due', function (): void {
    withHostedBilling();

    $workspace = lapseRenewalToPastDue();
    test()->travelTo(new DateTimeImmutable('2026-07-04 09:00:00', new DateTimeZone('UTC')));
    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'updated', ['status' => 'past_due']))->assertSuccessful();

    expect(AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->value('credits_remaining'))->toBe(Plan::Baseline->credits());
});

it('keeps a paying customer\'s credits and models through a failed renewal charge', function (): void {
    withHostedBilling();
    test()->travelTo(new DateTimeImmutable('2026-06-01 12:00:00', new DateTimeZone('UTC')));
    $workspace = stripeBillingWorkspace();
    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'created'))->assertSuccessful();
    sendStripeWebhook(paidDefaultSubscriptionEvent($workspace))->assertOk();
    $balance = AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->sole();
    $balance->update(['credits_remaining' => 1500, 'credits_used' => 500]);

    test()->travelTo(new DateTimeImmutable('2026-06-15 12:00:00', new DateTimeZone('UTC')));
    sendStripeWebhook(stripeSubscriptionEvent($workspace->refresh(), 'updated', ['status' => 'past_due']))->assertSuccessful();

    expect([$balance->refresh()->credits_remaining, $balance->credits_used])->toBe([1500, 500])
        ->and(resolve(Entitlements::class)->hasPremiumAi($workspace->refresh()))->toBeTrue();

    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'updated', ['status' => 'active']))->assertSuccessful();
    expect([$balance->refresh()->credits_remaining, $balance->credits_used])->toBe([1500, 500]);
});

it('refills a balance capped before its payment was verified', function (string $verifiedBy): void {
    withHostedBilling();
    $workspace = stripeBillingWorkspace();
    sendStripeWebhook(stripeSubscriptionEvent($workspace, 'created'))->assertOk();
    $paid = paidDefaultSubscriptionEvent($workspace);
    sendStripeWebhook($paid)->assertOk();
    DB::table('paid_subscriptions')->delete();
    $balance = AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->sole();
    $balance->update(['credits_remaining' => 1500, 'credits_used' => 500]);

    sendStripeWebhook(stripeSubscriptionEvent($workspace->refresh(), 'updated', ['cancel_at_period_end' => true]))->assertOk();
    expect($balance->refresh()->credits_remaining)->toBe(0);

    if ($verifiedBy === 'reconcile') {
        StripeRecorder::install()->respondTo('GET /v1/invoices', ['object' => 'list', 'has_more' => false, 'data' => [$paid['data']['object']]]);
        $this->artisan('billing:reconcile-subscription-payments --force')->assertSuccessful();
    } else {
        sendStripeWebhook($paid)->assertOk();
    }

    expect([$balance->refresh()->credits_remaining, $balance->credits_used])->toBe([Plan::Pro->credits(), 0])
        ->and(resolve(Entitlements::class)->hasPremiumAi($workspace->refresh()))->toBeTrue();
})->with(['reconcile', 'webhook']);

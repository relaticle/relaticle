<?php

declare(strict_types=1);

use App\Enums\DeletionReason;
use App\Enums\Plan;
use App\Models\Workspace;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Relaticle\Chat\Enums\AiCreditType;
use Relaticle\Chat\Models\AiCreditBalance;
use Relaticle\Chat\Models\AiCreditTransaction;
use Relaticle\Chat\Services\CreditService;
use Relaticle\Cloud\Admin\Actions\ResetCreditPeriod;
use Relaticle\Cloud\Admin\Filament\Resources\AiCreditBalanceResource;
use Relaticle\Cloud\Admin\Filament\Resources\AiCreditBalanceResource\Pages\ListAiCreditBalances;
use Relaticle\SystemAdmin\Enums\SystemAdministratorRole;
use Relaticle\SystemAdmin\Models\SystemAdministrator;
use Symfony\Component\HttpKernel\Exception\HttpException;

mutates(AiCreditBalanceResource::class);
mutates(CreditService::class);

beforeEach(function (): void {
    $this->admin = SystemAdministrator::factory()->create();
    $this->actingAs($this->admin, 'sysadmin');
    Filament::setCurrentPanel(Filament::getPanel('sysadmin'));
});

it('changes the plan, resets the period and logs an audit transaction', function (): void {
    withHostedBilling();

    $workspace = Workspace::factory()->create();
    AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->delete();
    AiCreditTransaction::query()->where('workspace_id', $workspace->getKey())->delete();
    $balance = AiCreditBalance::factory()->create([
        'workspace_id' => $workspace->getKey(),
        'credits_remaining' => 12,
        'credits_used' => 488,
    ]);

    livewire(ListAiCreditBalances::class)
        ->callAction(TestAction::make('changePlan')->table($balance), [
            'plan' => 'pro',
        ])
        ->assertHasNoActionErrors();

    $balance->refresh();
    expect($balance->credits_remaining)->toBe(Plan::Pro->credits())
        ->and($balance->credits_used)->toBe(0);

    expect($workspace->fresh()->plan)->toBe(Plan::Pro);

    $transaction = AiCreditTransaction::query()
        ->where('workspace_id', $workspace->getKey())
        ->where('type', AiCreditType::Adjustment)
        ->latest('id')
        ->first();

    expect($transaction)->not->toBeNull()
        ->and($transaction->credits_charged)->toBe(0)
        ->and($transaction->metadata['action'])->toBe('reset_period')
        ->and($transaction->metadata['plan'])->toBe('pro')
        ->and($transaction->metadata['allowance_granted'])->toBe(Plan::Pro->credits())
        ->and($transaction->metadata['previous_credits_remaining'])->toBe(12)
        ->and($transaction->metadata['previous_credits_used'])->toBe(488)
        ->and($transaction->metadata['sysadmin_id'])->toBe((string) $this->admin->getKey());
});

it('changes the plan and resets multiple balances via the bulk action', function (): void {
    withHostedBilling();

    $workspace1 = Workspace::factory()->create();
    $workspace2 = Workspace::factory()->create();
    AiCreditBalance::query()->where('workspace_id', $workspace1->getKey())->delete();
    $b1 = AiCreditBalance::factory()->create(['workspace_id' => $workspace1->getKey(), 'credits_remaining' => 0, 'credits_used' => 100]);
    AiCreditBalance::query()->where('workspace_id', $workspace2->getKey())->delete();
    $b2 = AiCreditBalance::factory()->create(['workspace_id' => $workspace2->getKey(), 'credits_remaining' => 5, 'credits_used' => 200]);

    livewire(ListAiCreditBalances::class)
        ->selectTableRecords([$b1->getKey(), $b2->getKey()])
        ->callAction(
            TestAction::make('changePlan')->table()->bulk(),
            data: ['plan' => 'enterprise'],
        )
        ->assertHasNoActionErrors();

    expect($b1->refresh()->credits_remaining)->toBe(Plan::Enterprise->credits())
        ->and($b2->refresh()->credits_remaining)->toBe(Plan::Enterprise->credits());
});

it('offers plan changes separately from resets and can remove a paid plan', function (): void {
    withHostedBilling();

    $workspace = Workspace::factory()->create(['plan' => Plan::Scale]);
    AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->delete();
    $balance = AiCreditBalance::factory()->create(['workspace_id' => $workspace->getKey()]);

    livewire(ListAiCreditBalances::class)
        ->mountAction(TestAction::make('resetPeriod')->table($balance))
        ->assertMountedActionModalDontSee('Enterprise')
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect($workspace->refresh()->plan)->toBe(Plan::Scale);

    livewire(ListAiCreditBalances::class)
        ->mountAction(TestAction::make('changePlan')->table($balance))
        ->assertMountedActionModalDontSee('Free')
        ->assertMountedActionModalSee(__('cloud::admin.credit_balances.no_paid_plan'))
        ->assertMountedActionModalSee('Pro')
        ->assertMountedActionModalSee('Scale')
        ->assertMountedActionModalSee('Enterprise')
        ->fillForm(['plan' => Plan::Baseline->value])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect($workspace->refresh()->plan)->toBe(Plan::default());
});

it('points a workspace with a valid Pro subscription to Start managed plan', function (): void {
    withHostedBilling();

    $workspace = Workspace::factory()->create();
    $workspace->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_reset_warning',
        'stripe_status' => 'active',
        'stripe_price' => 'price_pro_monthly_test',
        'quantity' => 1,
    ]);
    AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->delete();
    $balance = AiCreditBalance::factory()->create(['workspace_id' => $workspace->getKey()]);

    livewire(ListAiCreditBalances::class)
        ->mountAction(TestAction::make('changePlan')->table($balance))
        ->assertMountedActionModalSee('Start managed plan')
        ->assertMountedActionModalDontSee('Cancel the subscription in Stripe first');
});

it('warns that webhook sync restores a paid managed plan', function (): void {
    withHostedBilling();

    $workspace = Workspace::factory()->create();
    $workspace->subscriptions()->create([
        'type' => 'managed',
        'stripe_id' => 'sub_reset_managed_warning',
        'stripe_status' => 'active',
        'stripe_price' => 'price_inline_reset_managed',
        'quantity' => 1,
    ]);
    AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->delete();
    $balance = AiCreditBalance::factory()->create(['workspace_id' => $workspace->getKey()]);

    livewire(ListAiCreditBalances::class)
        ->mountAction(TestAction::make('changePlan')->table($balance))
        ->assertMountedActionModalSee('Cancel the subscription in Stripe first')
        ->assertMountedActionModalDontSee('Start managed plan');
});

it('cancels an inactivity countdown when the reset grants a paid plan, and keeps an owner request', function (DeletionReason $reason, string $plan, bool $cancelled): void {
    withHostedBilling();

    $workspace = Workspace::factory()->create(['scheduled_deletion_at' => now()->addDays(14)->startOfSecond(), 'deletion_reason' => $reason]);
    $balance = AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->firstOr(fn (): AiCreditBalance => AiCreditBalance::factory()->create(['workspace_id' => $workspace->getKey()]));

    livewire(ListAiCreditBalances::class)
        ->callAction(TestAction::make('changePlan')->table($balance), ['plan' => $plan])
        ->assertHasNoActionErrors();

    $workspace->refresh();

    expect($workspace->scheduled_deletion_at === null)->toBe($cancelled)
        ->and($workspace->deletion_reason)->toBe($cancelled ? null : $reason);
})->with([
    'inactivity, pro' => [DeletionReason::Inactivity, 'pro', true],
    'inactivity, baseline' => [DeletionReason::Inactivity, Plan::default()->value, false],
    'requested, pro' => [DeletionReason::Requested, 'pro', false],
]);

it('lets a super administrator grant a plan through the reset action', function (): void {
    withHostedBilling();

    $workspace = Workspace::factory()->create(['plan' => Plan::default()]);

    resolve(ResetCreditPeriod::class)->execute($this->admin, Plan::Enterprise, [$workspace]);

    expect($workspace->fresh()->plan)->toBe(Plan::Enterprise);
});

it('lets a plain administrator reset credits on the current plan but not choose a plan', function (): void {
    withHostedBilling();

    $administrator = SystemAdministrator::factory()->create(['role' => SystemAdministratorRole::Administrator]);
    $this->actingAs($administrator, 'sysadmin');

    $workspace = Workspace::factory()->create(['plan' => Plan::default(), 'trial_ends_at' => null, 'pro_trial_used_at' => now()->subDay()]);
    AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->delete();
    $balance = AiCreditBalance::factory()->create(['workspace_id' => $workspace->getKey(), 'credits_remaining' => 3, 'credits_used' => 47]);

    livewire(ListAiCreditBalances::class)
        ->assertActionHidden(TestAction::make('changePlan')->table($balance))
        ->mountAction(TestAction::make('resetPeriod')->table($balance))
        ->assertMountedActionModalDontSee('Enterprise')
        ->callMountedAction()
        ->assertHasNoActionErrors();

    livewire(ListAiCreditBalances::class)
        ->mountAction(TestAction::make('resetPeriod')->table($balance))
        ->set('mountedActions.0.data.plan', 'enterprise')
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect($workspace->fresh()->plan)->toBe(Plan::default())
        ->and($balance->refresh()->credits_used)->toBe(0)
        ->and($balance->credits_remaining)->toBe(Plan::trialCredits());
});

it('bulk resets credits without changing plans or exceeding trial limits', function (SystemAdministratorRole $role): void {
    withHostedBilling();

    $administrator = SystemAdministrator::factory()->create(['role' => $role]);
    $this->actingAs($administrator, 'sysadmin');

    $trial = Workspace::factory()->create(['plan' => Plan::Pro, 'trial_ends_at' => now()->addDay()]);
    $pro = Workspace::factory()->create(['plan' => Plan::Pro]);
    AiCreditBalance::query()->whereIn('workspace_id', [$trial->getKey(), $pro->getKey()])->delete();
    $trialBalance = AiCreditBalance::factory()->create(['workspace_id' => $trial->getKey(), 'credits_remaining' => 40, 'credits_used' => 10, 'purchased_credits' => 7]);
    $proBalance = AiCreditBalance::factory()->create(['workspace_id' => $pro->getKey(), 'credits_used' => 10]);

    $page = livewire(ListAiCreditBalances::class);
    if ($role === SystemAdministratorRole::Administrator) {
        $page->assertActionHidden(TestAction::make('changePlan')->table()->bulk());
    }

    $page->selectTableRecords([$trialBalance->getKey(), $proBalance->getKey()])
        ->mountAction(TestAction::make('resetPeriod')->table()->bulk())
        ->assertMountedActionModalDontSee('Enterprise')
        ->set('mountedActions.0.data.plan', 'enterprise')
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect($trial->fresh()->plan)->toBe(Plan::Pro)
        ->and($pro->fresh()->plan)->toBe(Plan::Pro)
        ->and($trialBalance->refresh()->credits_remaining)->toBe(Plan::trialCredits() + 7)
        ->and($proBalance->refresh()->credits_remaining)->toBe(Plan::Pro->credits());
})->with([SystemAdministratorRole::Administrator, SystemAdministratorRole::SuperAdministrator]);

it('rejects a plan grant from a plain administrator in the reset action class', function (): void {
    withHostedBilling();

    $administrator = SystemAdministrator::factory()->create(['role' => SystemAdministratorRole::Administrator]);
    $workspace = Workspace::factory()->create(['plan' => Plan::default()]);

    expect(fn () => resolve(ResetCreditPeriod::class)->execute($administrator, Plan::Enterprise, [$workspace]))
        ->toThrow(HttpException::class);

    expect($workspace->fresh()->plan)->toBe(Plan::default());
});

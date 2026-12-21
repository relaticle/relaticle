<?php

declare(strict_types=1);

use App\Enums\Plan;
use App\Features\Billing;
use App\Models\User;
use App\Models\Workspace;
use App\Services\SelfHostedEntitlements;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use Relaticle\Chat\Commands\ResetCreditsCommand;
use Relaticle\Chat\Models\AiCreditBalance;
use Relaticle\Chat\Models\AiCreditTransaction;
use Relaticle\Chat\Services\CreditPeriodResolver;
use Relaticle\Chat\Services\CreditService;
use Relaticle\Cloud\Entitlements\PlanEntitlements;

mutates(ResetCreditsCommand::class, CreditPeriodResolver::class, CreditService::class, SelfHostedEntitlements::class, PlanEntitlements::class);

it('resets credits for workspaces whose billing period has ended', function (): void {
    withHostedBilling();

    // Pinned mid-month: on the 31st, now()->subMonth() overflows forward (31 Jul -> 1 Jul),
    // so ->endOfMonth() lands on the CURRENT month end -- a period that has not ended yet.
    $this->travelTo(new DateTimeImmutable('2026-06-15 12:00:00', new DateTimeZone('UTC')));

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;

    AiCreditBalance::query()->updateOrCreate(['workspace_id' => $workspace->getKey()], [
        'workspace_id' => $workspace->getKey(),
        'credits_remaining' => 0,
        'credits_used' => 100,
        'period_starts_at' => now()->subMonths(2)->startOfMonth(),
        'period_ends_at' => now()->subMonth()->endOfMonth(),
    ]);

    $this->artisan('chat:reset-credits')->assertSuccessful();

    $balance = AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->first();
    expect($balance->credits_remaining)->toBe(Plan::Baseline->credits());
    expect($balance->credits_used)->toBe(0);
    expect($balance->period_ends_at->greaterThan(now()))->toBeTrue();
});

it('leaves an expired self-hosted balance untouched', function (): void {
    Feature::define(Billing::class, false);
    $this->travelTo(new DateTimeImmutable('2026-06-15 12:00:00', new DateTimeZone('UTC')));

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;

    AiCreditBalance::query()->updateOrCreate(['workspace_id' => $workspace->getKey()], [
        'workspace_id' => $workspace->getKey(),
        'credits_remaining' => 0,
        'credits_used' => 100,
        'period_starts_at' => now()->subMonths(2)->startOfMonth(),
        'period_ends_at' => now()->subMonth()->endOfMonth(),
    ]);
    $ledgerRowsBefore = AiCreditTransaction::query()->where('workspace_id', $workspace->getKey())->count();

    $this->artisan('chat:reset-credits')->assertSuccessful();

    $balance = AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->first();
    expect($balance->credits_remaining)->toBe(0)
        ->and($balance->credits_used)->toBe(100)
        ->and($balance->period_ends_at->lessThan(now()))->toBeTrue()
        ->and(AiCreditTransaction::query()->where('workspace_id', $workspace->getKey())->count())->toBe($ledgerRowsBefore);
});

it('does not reset credits for workspaces whose period has not yet ended', function (): void {
    withHostedBilling();

    $this->travelTo(new DateTimeImmutable('2026-06-15 12:00:00', new DateTimeZone('UTC')));

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;

    AiCreditBalance::query()->updateOrCreate(['workspace_id' => $workspace->getKey()], [
        'workspace_id' => $workspace->getKey(),
        'credits_remaining' => 42,
        'credits_used' => 58,
        'period_starts_at' => now()->startOfMonth(),
        'period_ends_at' => now()->endOfMonth(),
    ]);

    $this->artisan('chat:reset-credits')->assertSuccessful();

    expect(AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->value('credits_remaining'))->toBe(42);
});

it('anchors the reset period to the subscription anniversary, not the calendar month', function (): void {
    withHostedBilling();

    $this->travelTo(new DateTimeImmutable('2026-06-25 12:00:00', new DateTimeZone('UTC')));

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $workspace->forceFill(['plan' => Plan::Pro, 'stripe_id' => 'cus_anchor_test'])->save();

    $workspace->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_anchor_test',
        'stripe_status' => 'active',
        'stripe_price' => 'price_pro_monthly_test',
        'quantity' => 1,
        'created_at' => now()->subMonths(2)->subDays(5), // anchor: 2026-04-20 12:00
    ]);
    DB::table('paid_subscriptions')->insert(['stripe_id' => 'sub_anchor_test', 'invoice_id' => 'in_anchor', 'paid_at' => now()->subMonth()]);

    AiCreditBalance::query()->updateOrCreate(['workspace_id' => $workspace->getKey()], [
        'credits_remaining' => 0,
        'credits_used' => 100,
        'period_starts_at' => now()->subMonth()->subDays(5),
        'period_ends_at' => now()->subDays(5), // ended 2026-06-20, so the sweep must fire
    ]);

    $this->artisan('chat:reset-credits')->assertSuccessful();

    $balance = AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->sole();
    expect($balance->credits_remaining)->toBe(Plan::Pro->credits())
        ->and($balance->period_starts_at->toDateTimeString())->toBe('2026-06-20 12:00:00')
        ->and($balance->period_ends_at->toDateTimeString())->toBe('2026-07-20 12:00:00');
});

it('clamps anniversary cycles for month-end anchors without drifting', function (): void {
    withHostedBilling();

    $this->travelTo(new DateTimeImmutable('2026-03-05 09:00:00', new DateTimeZone('UTC')));

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $workspace->forceFill(['plan' => Plan::Pro, 'stripe_id' => 'cus_clamp_test'])->save();

    $workspace->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_clamp_test',
        'stripe_status' => 'active',
        'stripe_price' => 'price_pro_monthly_test',
        'quantity' => 1,
        'created_at' => new DateTimeImmutable('2026-01-31 10:00:00', new DateTimeZone('UTC')),
    ]);

    AiCreditBalance::query()->updateOrCreate(['workspace_id' => $workspace->getKey()], [
        'credits_remaining' => 0,
        'credits_used' => 50,
        'period_starts_at' => now()->subMonths(2),
        'period_ends_at' => now()->subDay(),
    ]);

    $this->artisan('chat:reset-credits')->assertSuccessful();

    $balance = AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->sole();
    // Cycle containing Mar 5: [Feb 28 10:00, Mar 31 10:00), both computed from the Jan 31 anchor.
    expect($balance->period_starts_at->toDateTimeString())->toBe('2026-02-28 10:00:00')
        ->and($balance->period_ends_at->toDateTimeString())->toBe('2026-03-31 10:00:00');
});

it('resolves the correct cycle inside the diffInMonths under-estimate window', function (): void {
    withHostedBilling();

    // diffInMonths(anchor=Jan 31 10:00, now=Feb 28 16:00) truncates to 0 elapsed
    // months, which would place a naive period_ends_at at Feb 28 10:00 --
    // already in the past relative to now(). This is the ~14-hour window
    // (Feb 28 10:00-23:59:59) where the fractional/overflow-style estimate
    // Carbon's diffInMonths() returns disagrees with the clamped
    // addMonthsNoOverflow() cycle boundaries.
    $this->travelTo(new DateTimeImmutable('2026-02-28 16:00:00', new DateTimeZone('UTC')));

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $workspace->forceFill(['plan' => Plan::Pro, 'stripe_id' => 'cus_underestimate_test'])->save();

    $workspace->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_underestimate_test',
        'stripe_status' => 'active',
        'stripe_price' => 'price_pro_monthly_test',
        'quantity' => 1,
        'created_at' => new DateTimeImmutable('2026-01-31 10:00:00', new DateTimeZone('UTC')),
    ]);

    AiCreditBalance::query()->updateOrCreate(['workspace_id' => $workspace->getKey()], [
        'credits_remaining' => 0,
        'credits_used' => 20,
        'period_starts_at' => now()->subMonths(2),
        'period_ends_at' => now()->subHour(),
    ]);

    $this->artisan('chat:reset-credits')->assertSuccessful();

    $balance = AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->sole();
    expect($balance->period_starts_at->toDateTimeString())->toBe('2026-02-28 10:00:00')
        ->and($balance->period_ends_at->toDateTimeString())->toBe('2026-03-31 10:00:00');
});

it('holds the anniversary-cycle invariant across a two-year sweep for a month-end anchor', function (): void {
    withHostedBilling();

    $anchor = new DateTimeImmutable('2026-01-31 10:00:00', new DateTimeZone('UTC'));

    $this->travelTo($anchor);

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $workspace->forceFill(['plan' => Plan::Pro, 'stripe_id' => 'cus_invariant_sweep_test'])->save();

    $workspace->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_invariant_sweep_test',
        'stripe_status' => 'active',
        'stripe_price' => 'price_pro_monthly_test',
        'quantity' => 1,
        'created_at' => $anchor,
    ]);

    $resolver = resolve(CreditPeriodResolver::class);
    $cursor = Date::instance($anchor);
    $sweepEnd = $cursor->copy()->addYears(2);

    while ($cursor->lessThan($sweepEnd)) {
        $this->travelTo($cursor);

        $bounds = $resolver->boundsFor($workspace);

        expect($bounds['start']->lessThanOrEqualTo($cursor))->toBeTrue()
            ->and($cursor->lessThan($bounds['end']))->toBeTrue();

        $cursor = $cursor->copy()->addHours(6);
    }
});

it('keeps calendar-month periods for workspaces with no subscription and no trial', function (): void {
    withHostedBilling();

    $this->travelTo(new DateTimeImmutable('2026-06-15 12:00:00', new DateTimeZone('UTC')));

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;

    AiCreditBalance::query()->updateOrCreate(['workspace_id' => $workspace->getKey()], [
        'credits_remaining' => 0,
        'credits_used' => 10,
        'period_starts_at' => now()->subMonths(2)->startOfMonth(),
        'period_ends_at' => now()->subMonth()->endOfMonth(),
    ]);

    $this->artisan('chat:reset-credits')->assertSuccessful();

    $balance = AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->sole();
    expect($balance->period_starts_at->toDateTimeString())->toBe(now()->startOfMonth()->toDateTimeString())
        ->and($balance->period_ends_at->toDateTimeString())->toBe(now()->endOfMonth()->toDateTimeString());
});

it('resets credits for two or more expired workspaces processed in the same run', function (): void {
    withHostedBilling();

    // Unlike ProcessTrialsCommand's chunkById(), this command fetches each workspace
    // with a per-iteration find() -- a single-row query never arms Eloquent's
    // strict lazy-loading guard, so this loop shape stays safe as workspace count grows.
    $this->travelTo(new DateTimeImmutable('2026-06-15 12:00:00', new DateTimeZone('UTC')));

    $workspaceA = Workspace::factory()->create();
    $workspaceB = Workspace::factory()->create();

    foreach ([$workspaceA, $workspaceB] as $workspace) {
        AiCreditBalance::query()->updateOrCreate(['workspace_id' => $workspace->getKey()], [
            'workspace_id' => $workspace->getKey(),
            'credits_remaining' => 0,
            'credits_used' => 100,
            'period_starts_at' => now()->subMonths(2)->startOfMonth(),
            'period_ends_at' => now()->subMonth()->endOfMonth(),
        ]);
    }

    $this->artisan('chat:reset-credits')->assertSuccessful();

    expect(AiCreditBalance::query()->where('workspace_id', $workspaceA->getKey())->value('credits_remaining'))->toBe(Plan::Baseline->credits())
        ->and(AiCreditBalance::query()->where('workspace_id', $workspaceB->getKey())->value('credits_remaining'))->toBe(Plan::Baseline->credits());
});

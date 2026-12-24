<?php

declare(strict_types=1);

use App\Contracts\Entitlements;
use App\Enums\Plan;
use App\Features\Billing;
use App\Models\User;
use App\Models\Workspace;
use App\Services\NoBilling;
use App\Services\SelfHostedEntitlements;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Pennant\Feature;
use Relaticle\Chat\Http\Controllers\ChatController;
use Relaticle\Chat\Jobs\ProcessChatMessage;
use Relaticle\Chat\Models\AiCreditBalance;
use Relaticle\Chat\Models\AiCreditTransaction;
use Relaticle\Chat\Services\CreditService;
use Relaticle\Cloud\Billing\StripeBilling;
use Relaticle\Cloud\Entitlements\PlanEntitlements;

mutates(ChatController::class, CreditService::class, SelfHostedEntitlements::class, PlanEntitlements::class, NoBilling::class, StripeBilling::class);

beforeEach(function (): void {
    Queue::fake();
});

it('returns plan-aware copy when a Free user is out of credits', function (): void {
    withHostedBilling();

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $workspace->forceFill(['hosted_free_grandfathered_at' => now()])->save();

    AiCreditBalance::query()->updateOrCreate(['workspace_id' => $workspace->getKey()], [
        'workspace_id' => $workspace->getKey(),
        'credits_remaining' => 0,
        'credits_used' => Plan::Baseline->credits(),
        'period_starts_at' => now()->startOfMonth(),
        'period_ends_at' => now()->endOfMonth(),
    ]);

    $conversationId = (string) Str::uuid7();
    DB::table('agent_conversations')->insert([
        'id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => (string) $user->getKey(),
        'workspace_id' => $workspace->getKey(),
        'title' => 'test',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $response = $this->actingAs($user)->postJson("/chat/{$conversationId}", [
        'document' => ['type' => 'doc', 'content' => [
            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'hi']]],
        ]],
    ]);

    $response->assertStatus(402);
    $response->assertJsonStructure([
        'error',
        'message',
        'plan',
        'allowance',
        'reset_on',
        'upgrade_available',
    ]);
    expect($response->json('error'))->toBe('credits_exhausted');
    expect($response->json('plan'))->toBe('baseline');
    expect($response->json('allowance'))->toBe(Plan::Baseline->credits());
    expect($response->json('upgrade_available'))->toBeTrue();
});

it('marks upgrade_available false for Pro users', function (): void {
    withHostedBilling();

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $workspace->plan = Plan::Pro;
    $workspace->save();

    AiCreditBalance::query()->updateOrCreate(['workspace_id' => $workspace->getKey()], [
        'workspace_id' => $workspace->getKey(),
        'credits_remaining' => 0,
        'credits_used' => Plan::Pro->credits(),
        'period_starts_at' => now()->startOfMonth(),
        'period_ends_at' => now()->endOfMonth(),
    ]);

    $conversationId = (string) Str::uuid7();
    DB::table('agent_conversations')->insert([
        'id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => (string) $user->getKey(),
        'workspace_id' => $workspace->getKey(),
        'title' => 'test',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $response = $this->actingAs($user)->postJson("/chat/{$conversationId}", [
        'document' => ['type' => 'doc', 'content' => [
            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'hi']]],
        ]],
    ]);

    $response->assertStatus(402);
    expect($response->json('plan'))->toBe('pro');
    expect($response->json('allowance'))->toBe(Plan::Pro->credits());
    expect($response->json('upgrade_available'))->toBeFalse();
});

it('marks upgrade_available false for Enterprise users', function (): void {
    withHostedBilling();

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $workspace->plan = Plan::Enterprise;
    $workspace->save();

    AiCreditBalance::query()->updateOrCreate(['workspace_id' => $workspace->getKey()], [
        'workspace_id' => $workspace->getKey(),
        'credits_remaining' => 0,
        'credits_used' => Plan::Enterprise->credits(),
        'period_starts_at' => now()->startOfMonth(),
        'period_ends_at' => now()->endOfMonth(),
    ]);

    $conversationId = (string) Str::uuid7();
    DB::table('agent_conversations')->insert([
        'id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => (string) $user->getKey(),
        'workspace_id' => $workspace->getKey(),
        'title' => 'test',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $response = $this->actingAs($user)->postJson("/chat/{$conversationId}", [
        'document' => ['type' => 'doc', 'content' => [
            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'hi']]],
        ]],
    ]);

    $response->assertStatus(402);
    expect($response->json('plan'))->toBe('enterprise');
    expect($response->json('upgrade_available'))->toBeFalse();
});

it('mentions the plan name in the message', function (): void {
    withHostedBilling();

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $workspace->forceFill(['hosted_free_grandfathered_at' => now()])->save();

    AiCreditBalance::query()->updateOrCreate(['workspace_id' => $workspace->getKey()], [
        'workspace_id' => $workspace->getKey(),
        'credits_remaining' => 0,
        'credits_used' => Plan::Baseline->credits(),
        'period_starts_at' => now()->startOfMonth(),
        'period_ends_at' => now()->endOfMonth(),
    ]);

    $conversationId = (string) Str::uuid7();
    DB::table('agent_conversations')->insert([
        'id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => (string) $user->getKey(),
        'workspace_id' => $workspace->getKey(),
        'title' => 'test',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $response = $this->actingAs($user)->postJson("/chat/{$conversationId}", [
        'document' => ['type' => 'doc', 'content' => [
            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'hi']]],
        ]],
    ]);

    $response->assertStatus(402);
    expect($response->json('message'))->toContain(__('billing.plans.legacy_free'));
    expect($response->json('message'))->toContain((string) Plan::Baseline->credits());
});

it('offers a top-up url only after payment on the current subscription', function (bool $paid): void {
    withHostedBilling();
    config()->set('services.stripe.credit_packs.small', ['price' => 'price_credits_1k_test', 'credits' => 1000]);

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $workspace->plan = Plan::Pro;
    $workspace->save();

    if ($paid) {
        DB::table('paid_subscriptions')->insert(['stripe_id' => 'sub_test_top_up', 'invoice_id' => 'in_paid', 'paid_at' => now()]);
    }

    $workspace->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_test_top_up',
        'stripe_status' => 'active',
        'stripe_price' => 'price_pro_monthly_test',
        'quantity' => 1,
    ]);

    AiCreditBalance::query()->updateOrCreate(['workspace_id' => $workspace->getKey()], [
        'workspace_id' => $workspace->getKey(),
        'credits_remaining' => 0,
        'credits_used' => Plan::Pro->credits(),
        'period_starts_at' => now()->startOfMonth(),
        'period_ends_at' => now()->endOfMonth(),
    ]);

    $conversationId = (string) Str::uuid7();
    DB::table('agent_conversations')->insert([
        'id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => (string) $user->getKey(),
        'workspace_id' => $workspace->getKey(),
        'title' => 'test',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $response = $this->actingAs($user)->postJson("/chat/{$conversationId}", [
        'document' => ['type' => 'doc', 'content' => [
            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'hi']]],
        ]],
    ]);

    $response->assertStatus(402);
    expect($response->json('top_up_available'))->toBe($paid);
    expect($response->json('top_up_url'))->toBe($paid ? url("/app/{$workspace->slug}/billing") : null);
    expect($response->json('upgrade_available'))->toBeFalse();
    expect($response->json('awaiting_payment'))->toBe(! $paid);
    expect($response->json('upgrade_url'))->toBe($paid ? null : url("/app/{$workspace->slug}/billing"));
})->with([true, false]);

it('offers no billing link when a metered turn runs out of credits while billing is off', function (Plan $plan): void {
    config()->set('services.stripe.credit_packs.small', ['price' => 'price_credits_1k_test', 'credits' => 1000]);
    $this->app->bind(Entitlements::class, fn (): Entitlements => new class implements Entitlements
    {
        public function metersCredits(Workspace $workspace): bool
        {
            return true;
        }

        public function creditAllowance(Workspace $workspace): int
        {
            return 0;
        }

        public function hasPremiumAi(Workspace $workspace): bool
        {
            return true;
        }

        public function modelPlan(?Workspace $workspace): ?Plan
        {
            return null;
        }

        public function chatRateLimit(Workspace $workspace): int
        {
            return 60;
        }

        public function allowsAccess(Workspace $workspace): bool
        {
            return true;
        }

        public function mailboxLimit(Workspace $workspace): ?int
        {
            return null;
        }

        public function enrichmentAllowance(Workspace $workspace): int
        {
            return 0;
        }

        public function allowsAutofill(Workspace $workspace): bool
        {
            return false;
        }

        public function allowsSequences(Workspace $workspace): bool
        {
            return false;
        }
    });

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $workspace->plan = $plan;
    $workspace->save();

    AiCreditBalance::query()->updateOrCreate(['workspace_id' => $workspace->getKey()], [
        'workspace_id' => $workspace->getKey(),
        'credits_remaining' => 0,
        'credits_used' => $plan->credits(),
        'period_starts_at' => now()->startOfMonth(),
        'period_ends_at' => now()->endOfMonth(),
    ]);

    $conversationId = (string) Str::uuid7();
    DB::table('agent_conversations')->insert([
        'id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => (string) $user->getKey(),
        'workspace_id' => $workspace->getKey(),
        'title' => 'test',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $response = $this->actingAs($user)->postJson("/chat/{$conversationId}", [
        'document' => ['type' => 'doc', 'content' => [
            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'hi']]],
        ]],
    ]);

    $response->assertStatus(402);
    expect($response->json('upgrade_url'))->toBeNull()
        ->and($response->json('top_up_available'))->toBeFalse()
        ->and($response->json('top_up_url'))->toBeNull();
})->with([Plan::Baseline, Plan::Pro]);

it('gives baseline workspaces the upgrade shape and no top-up', function (): void {
    withHostedBilling();

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $workspace->forceFill(['hosted_free_grandfathered_at' => now()])->save();

    AiCreditBalance::query()->updateOrCreate(['workspace_id' => $workspace->getKey()], [
        'workspace_id' => $workspace->getKey(),
        'credits_remaining' => 0,
        'credits_used' => Plan::Baseline->credits(),
        'period_starts_at' => now()->startOfMonth(),
        'period_ends_at' => now()->endOfMonth(),
    ]);

    $conversationId = (string) Str::uuid7();
    DB::table('agent_conversations')->insert([
        'id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => (string) $user->getKey(),
        'workspace_id' => $workspace->getKey(),
        'title' => 'test',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $response = $this->actingAs($user)->postJson("/chat/{$conversationId}", [
        'document' => ['type' => 'doc', 'content' => [
            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'hi']]],
        ]],
    ]);

    $response->assertStatus(402);
    expect($response->json('upgrade_available'))->toBeTrue();
    expect($response->json('top_up_available'))->toBeFalse();
    expect($response->json('top_up_url'))->toBeNull();
});

it('sends a paid workspace without a current plan to billing without a plan name or a top-up', function (): void {
    withHostedBilling();
    config()->set('services.stripe.credit_packs.small', ['price' => 'price_credits_1k_test', 'credits' => 1000]);

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $workspace->forceFill(['plan' => Plan::Baseline, 'hosted_free_grandfathered_at' => null])->save();
    $workspace->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_planless_credits',
        'stripe_status' => 'active',
        'stripe_price' => null,
        'quantity' => 1,
    ]);
    DB::table('paid_subscriptions')->insert(['stripe_id' => 'sub_planless_credits', 'invoice_id' => 'in_paid', 'paid_at' => now()]);
    expect($workspace->refresh()->currentPlan())->toBeNull();

    AiCreditBalance::query()->updateOrCreate(['workspace_id' => $workspace->getKey()], [
        'workspace_id' => $workspace->getKey(),
        'credits_remaining' => 0,
        'credits_used' => Plan::Baseline->credits(),
        'period_starts_at' => now()->startOfMonth(),
        'period_ends_at' => now()->endOfMonth(),
    ]);

    $conversationId = (string) Str::uuid7();
    DB::table('agent_conversations')->insert([
        'id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => (string) $user->getKey(),
        'workspace_id' => $workspace->getKey(),
        'title' => 'test',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $response = $this->actingAs($user)->postJson("/chat/{$conversationId}", [
        'document' => ['type' => 'doc', 'content' => [
            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'hi']]],
        ]],
    ]);

    $response->assertStatus(402);
    expect($response->json('message'))->toBe(__("You've used all your AI credits"))
        ->and($response->json('upgrade_url'))->toBe(url("/app/{$workspace->slug}/billing"))
        ->and($response->json('top_up_available'))->toBeFalse();
});

it('withholds the top-up url when no credit pack has a configured price', function (): void {
    withHostedBilling();
    config()->set('services.stripe.credit_packs', [
        'small' => ['price' => null, 'credits' => 1000],
        'large' => ['price' => null, 'credits' => 5000],
    ]);

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $workspace->plan = Plan::Pro;
    $workspace->save();

    $workspace->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_test_no_packs',
        'stripe_status' => 'active',
        'stripe_price' => 'price_pro_monthly_test',
        'quantity' => 1,
    ]);
    DB::table('paid_subscriptions')->insert(['stripe_id' => 'sub_test_no_packs', 'invoice_id' => 'in_paid', 'paid_at' => now()]);

    AiCreditBalance::query()->updateOrCreate(['workspace_id' => $workspace->getKey()], [
        'workspace_id' => $workspace->getKey(),
        'credits_remaining' => 0,
        'credits_used' => Plan::Pro->credits(),
        'period_starts_at' => now()->startOfMonth(),
        'period_ends_at' => now()->endOfMonth(),
    ]);

    $conversationId = (string) Str::uuid7();
    DB::table('agent_conversations')->insert([
        'id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => (string) $user->getKey(),
        'workspace_id' => $workspace->getKey(),
        'title' => 'test',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $response = $this->actingAs($user)->postJson("/chat/{$conversationId}", [
        'document' => ['type' => 'doc', 'content' => [
            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'hi']]],
        ]],
    ]);

    $response->assertStatus(402);
    expect($response->json('top_up_available'))->toBeFalse();
    expect($response->json('top_up_url'))->toBeNull();
});

it('names the Free allowance, not the Pro one, when a past-due workspace runs out', function (): void {
    withHostedBilling();

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $workspace->plan = Plan::Pro;
    $workspace->save();

    $workspace->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_test_past_due_exhausted',
        'stripe_status' => 'past_due',
        'stripe_price' => 'price_pro_monthly_test',
        'quantity' => 1,
    ]);
    DB::table('paid_subscriptions')->insert(['stripe_id' => 'sub_test_past_due_exhausted', 'invoice_id' => 'in_paid', 'paid_at' => now()]);

    AiCreditBalance::query()->updateOrCreate(['workspace_id' => $workspace->getKey()], [
        'workspace_id' => $workspace->getKey(),
        'credits_remaining' => 0,
        'credits_used' => Plan::Baseline->credits(),
        'period_starts_at' => now()->startOfMonth(),
        'period_ends_at' => now()->endOfMonth(),
    ]);

    $conversationId = (string) Str::uuid7();
    DB::table('agent_conversations')->insert([
        'id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => (string) $user->getKey(),
        'workspace_id' => $workspace->getKey(),
        'title' => 'test',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $response = $this->actingAs($user)->postJson("/chat/{$conversationId}", [
        'document' => ['type' => 'doc', 'content' => [
            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'hi']]],
        ]],
    ]);

    $response->assertStatus(402);
    expect($response->json('allowance'))->toBe(Plan::Baseline->credits())
        ->and($response->json('allowance'))->not->toBe(Plan::Pro->credits())
        ->and($response->json('message'))->toContain((string) Plan::Baseline->credits());
});

it('names the reset day the way the billing page does', function (): void {
    withHostedBilling();

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $workspace->forceFill(['hosted_free_grandfathered_at' => now()])->save();

    $balance = AiCreditBalance::query()->updateOrCreate(['workspace_id' => $workspace->getKey()], [
        'workspace_id' => $workspace->getKey(),
        'credits_remaining' => 0,
        'credits_used' => Plan::Baseline->credits(),
        'period_starts_at' => now()->startOfMonth(),
        'period_ends_at' => now()->endOfMonth(),
    ]);

    $conversationId = (string) Str::uuid7();
    DB::table('agent_conversations')->insert([
        'id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => (string) $user->getKey(),
        'workspace_id' => $workspace->getKey(),
        'title' => 'test',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $response = $this->actingAs($user)->postJson("/chat/{$conversationId}", [
        'document' => ['type' => 'doc', 'content' => [
            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'hi']]],
        ]],
    ]);

    $response->assertStatus(402);
    expect($response->json('reset_on'))->toBe($balance->period_ends_at->toFormattedDateString());
});

it('lets a self-hosted workspace send with no credits left', function (): void {
    Feature::define(Billing::class, false);

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;

    AiCreditBalance::query()->updateOrCreate(['workspace_id' => $workspace->getKey()], [
        'workspace_id' => $workspace->getKey(),
        'credits_remaining' => 0,
        'credits_used' => Plan::Baseline->credits(),
        'period_starts_at' => now()->startOfMonth(),
        'period_ends_at' => now()->endOfMonth(),
    ]);

    $conversationId = (string) Str::uuid7();
    DB::table('agent_conversations')->insert([
        'id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => (string) $user->getKey(),
        'workspace_id' => $workspace->getKey(),
        'title' => 'test',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $ledgerRowsBefore = AiCreditTransaction::query()->where('workspace_id', $workspace->getKey())->count();

    $this->actingAs($user)->postJson("/chat/{$conversationId}", [
        'document' => ['type' => 'doc', 'content' => [
            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'hi']]],
        ]],
    ])->assertSuccessful();

    Queue::assertPushed(ProcessChatMessage::class);
    expect(AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->value('credits_remaining'))->toBe(0)
        ->and(AiCreditTransaction::query()->where('workspace_id', $workspace->getKey())->count())->toBe($ledgerRowsBefore);
});

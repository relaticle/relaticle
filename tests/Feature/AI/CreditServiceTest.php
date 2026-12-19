<?php

declare(strict_types=1);

use App\Enums\Plan;
use App\Models\User;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Relaticle\Chat\Enums\AiCreditType;
use Relaticle\Chat\Models\AiCreditBalance;
use Relaticle\Chat\Services\CreditService;
use Relaticle\Chat\Services\ModelRegistry;
use Tests\Helpers\ChatCatalog;

mutates(CreditService::class);

beforeEach(function (): void {
    $this->user = User::factory()->withPersonalWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->service = resolve(CreditService::class);
});

it('returns zero balance when no balance record exists', function (): void {
    AiCreditBalance::query()->where('workspace_id', $this->workspace->getKey())->delete();

    expect($this->service->getBalance($this->workspace))->toBe(0);
});

it('reports has credits when balance is positive', function (): void {
    withHostedBilling();
    $this->service = resolve(CreditService::class);

    AiCreditBalance::query()->updateOrCreate(['workspace_id' => $this->workspace->getKey()], [
        'workspace_id' => $this->workspace->getKey(),
        'credits_remaining' => 50,
        'credits_used' => 0,
        'period_starts_at' => now()->startOfMonth(),
        'period_ends_at' => now()->endOfMonth(),
    ]);

    expect($this->service->hasCredits($this->workspace))->toBeTrue();
});

it('reports no credits when balance is zero', function (): void {
    withHostedBilling();
    $this->service = resolve(CreditService::class);

    AiCreditBalance::query()->updateOrCreate(['workspace_id' => $this->workspace->getKey()], [
        'workspace_id' => $this->workspace->getKey(),
        'credits_remaining' => 0,
        'credits_used' => 100,
        'period_starts_at' => now()->startOfMonth(),
        'period_ends_at' => now()->endOfMonth(),
    ]);

    expect($this->service->hasCredits($this->workspace))->toBeFalse();
});

it('deducts credits and logs a transaction', function (): void {
    withHostedBilling();
    $this->service = resolve(CreditService::class);

    AiCreditBalance::query()->updateOrCreate(['workspace_id' => $this->workspace->getKey()], [
        'workspace_id' => $this->workspace->getKey(),
        'credits_remaining' => 100,
        'credits_used' => 0,
        'period_starts_at' => now()->startOfMonth(),
        'period_ends_at' => now()->endOfMonth(),
    ]);

    DB::table('agent_conversations')->insert([
        'id' => 'conv-123',
        'participant_type' => 'user',
        'participant_id' => $this->user->getKey(),
        'workspace_id' => $this->workspace->getKey(),
        'title' => 'Deduct test',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->service->deduct(
        workspace: $this->workspace,
        user: $this->user,
        type: AiCreditType::Chat,
        model: 'claude-sonnet-4-6',
        inputTokens: 500,
        outputTokens: 200,
        toolCallsCount: 2,
        conversationId: 'conv-123',
    );

    $balance = AiCreditBalance::query()->where('workspace_id', $this->workspace->getKey())->first();
    expect($balance->credits_remaining)->toBe(98)
        ->and($balance->credits_used)->toBe(2);

    $this->assertDatabaseHas('ai_credit_transactions', [
        'workspace_id' => $this->workspace->getKey(),
        'user_id' => $this->user->getKey(),
        'conversation_id' => 'conv-123',
        'type' => 'chat',
        'model' => 'claude-sonnet-4-6',
        'credits_charged' => 2,
    ]);
});

it('calculates credits with model multiplier', function (): void {
    $credits = $this->service->calculateCredits(
        model: 'claude-opus-5',
        toolCallsCount: 0,
    );

    expect($credits)->toBe(3);
});

/**
 * A turn enqueued before a model was retired settles after it. Reading the multiplier
 * off the picker instead of the whole catalog re-priced that settlement at 1x, silently
 * undercharging every Opus turn still in flight across the change.
 */
it('charges a retired model the multiplier it was retired on', function (): void {
    config()->set('chat.models', [
        ChatCatalog::entry(),
        ChatCatalog::entry([
            'key' => 'retired:claude-opus-4-7',
            'model' => 'claude-opus-4-7',
            'credit_multiplier' => 3.0,
            'enabled' => false,
        ]),
    ]);
    app()->forgetInstance(ModelRegistry::class);

    expect(resolve(CreditService::class)->calculateCredits(
        model: 'claude-opus-4-7',
        toolCallsCount: 0,
    ))->toBe(3);
});

it('adds tool call bonus to credit calculation', function (): void {
    $credits = $this->service->calculateCredits(
        model: 'claude-sonnet-4-6',
        toolCallsCount: 4,
    );

    // 1 base * 1.0 multiplier + 4 * 0.5 bonus = 3
    expect($credits)->toBe(3);
});

it('adds web search cost after rounding the model and tool cost', function (): void {
    $credits = $this->service->calculateCredits(
        model: 'claude-sonnet-4-6',
        toolCallsCount: 1,
        webSearchCount: 2,
    );

    expect($credits)->toBe(6);
});

it('resets period credits', function (): void {
    withHostedBilling();
    $this->service = resolve(CreditService::class);

    $this->travelTo(Date::create(2026, 4, 1));

    AiCreditBalance::query()->updateOrCreate(['workspace_id' => $this->workspace->getKey()], [
        'workspace_id' => $this->workspace->getKey(),
        'credits_remaining' => 5,
        'credits_used' => 95,
        'period_starts_at' => now()->subMonth()->startOfMonth(),
        'period_ends_at' => now()->subMonth()->endOfMonth(),
    ]);

    $this->service->resetPeriod($this->workspace);

    $balance = AiCreditBalance::query()->where('workspace_id', $this->workspace->getKey())->first();
    expect($balance->credits_remaining)->toBe(Plan::Baseline->credits())
        ->and($balance->credits_used)->toBe(0)
        ->and($balance->period_starts_at->format('Y-m-d'))->toBe('2026-04-01');
});

it('uses default multiplier for unknown models', function (): void {
    $credits = $this->service->calculateCredits(
        model: 'some-unknown-model',
        toolCallsCount: 0,
    );

    expect($credits)->toBe(1);
});

it('auto-creates a zero balance when deduct is called on a missing workspace', function (): void {
    withHostedBilling();
    $this->service = resolve(CreditService::class);

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->delete();

    expect(AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->exists())->toBeFalse();

    resolve(CreditService::class)->deduct(
        workspace: $workspace,
        user: $user,
        type: AiCreditType::Chat,
        model: 'claude-sonnet-4-6',
        inputTokens: 100,
        outputTokens: 50,
    );

    expect(AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->exists())->toBeTrue();
});

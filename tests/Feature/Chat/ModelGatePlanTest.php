<?php

declare(strict_types=1);

use App\Enums\CreationSource;
use App\Enums\Plan;
use App\Features\Billing;
use App\Models\Company;
use App\Models\User;
use App\Models\Workspace;
use App\Services\SelfHostedEntitlements;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Pennant\Feature;
use Relaticle\Chat\Http\Controllers\ChatController;
use Relaticle\Chat\Jobs\ProcessChatMessage;
use Relaticle\Chat\Models\AiCreditBalance;
use Relaticle\Chat\Services\AiModelResolver;
use Relaticle\Chat\Services\ModelRegistry;
use Relaticle\Cloud\Entitlements\PlanEntitlements;
use Tests\Helpers\ChatCatalog;
use Tests\Helpers\ChatDocument;

mutates(ChatController::class, SelfHostedEntitlements::class, PlanEntitlements::class);

it('rejects an Opus request from a grandfathered Free user with a 403', function (): void {
    withHostedBilling();

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $workspace->forceFill(['hosted_free_grandfathered_at' => now()])->save();
    expect($workspace->plan)->toBe(Plan::Baseline);

    AiCreditBalance::query()->updateOrCreate(['workspace_id' => $workspace->getKey()], [
        'credits_remaining' => 100,
        'credits_used' => 0,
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
        'document' => ChatDocument::fromText('hi'),
        'model' => 'claude-opus-5-5',
    ]);

    $response->assertStatus(403);
    $response->assertJson([
        'error' => 'model_not_allowed',
        'plan' => 'baseline',
    ]);
    expect($response->json('message'))->toContain(__('billing.plans.legacy_free'));
    expect($response->json('upgrade_available'))->toBeTrue();
    expect($response->json('upgrade_url'))->toBeString();
});

it('lets a self-hosted workspace send with a Pro-only model', function (): void {
    Queue::fake();
    Feature::define(Billing::class, false);

    $user = User::factory()->withPersonalWorkspace()->create();
    expect($user->currentWorkspace->plan)->toBe(Plan::Baseline);

    $this->actingAs($user)->postJson('/chat/'.seedGateConversation($user), [
        'document' => ChatDocument::fromText('hi'),
        'model' => 'claude-opus-5-5',
    ])->assertSuccessful();

    Queue::assertPushed(
        ProcessChatMessage::class,
        fn (ProcessChatMessage $job): bool => (fn (): array => $this->resolved)->call($job)['id'] === 'claude-opus-5-5',
    );
});

it('picks a Pro-only model first in the auto chain on a self-hosted install', function (): void {
    Feature::define(Billing::class, false);
    useProFirstAutoChain();

    $user = User::factory()->withPersonalWorkspace()->create();

    expect(resolve(AiModelResolver::class)->resolve($user)['model'])->toBe('claude-opus-5');
});

it('allows an Opus request from a Pro user', function (): void {
    withHostedBilling();

    Queue::fake();

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $workspace->plan = Plan::Pro;
    $workspace->save();

    AiCreditBalance::query()->updateOrCreate(['workspace_id' => $workspace->getKey()], [
        'credits_remaining' => 100,
        'credits_used' => 0,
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
        'document' => ChatDocument::fromText('hi'),
        'model' => 'claude-opus-5-5',
    ]);

    $response->assertStatus(200);
});

it('allows a Free user to send with no explicit model (defaults to Auto)', function (): void {
    withHostedBilling();

    Queue::fake();

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $workspace->forceFill(['hosted_free_grandfathered_at' => now()])->save();
    expect($workspace->plan)->toBe(Plan::Baseline);

    AiCreditBalance::query()->updateOrCreate(['workspace_id' => $workspace->getKey()], [
        'credits_remaining' => 100,
        'credits_used' => 0,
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
        'document' => ChatDocument::fromText('hi'),
        // no model, so it defaults to Auto via resolver
    ]);

    $response->assertStatus(200);
});

it('allows a Free user to explicitly pick Sonnet', function (): void {
    withHostedBilling();

    Queue::fake();

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $workspace->forceFill(['hosted_free_grandfathered_at' => now()])->save();
    expect($workspace->plan)->toBe(Plan::Baseline);

    AiCreditBalance::query()->updateOrCreate(['workspace_id' => $workspace->getKey()], [
        'credits_remaining' => 100,
        'credits_used' => 0,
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
        'document' => ChatDocument::fromText('hi'),
        'model' => 'claude-sonnet-5',
    ]);

    $response->assertStatus(200);
});

it('rejects a GPT-5 request from a Free user with a 403', function (): void {
    withHostedBilling();

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $workspace->forceFill(['hosted_free_grandfathered_at' => now()])->save();

    AiCreditBalance::query()->updateOrCreate(['workspace_id' => $workspace->getKey()], [
        'credits_remaining' => 100,
        'credits_used' => 0,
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
        'document' => ChatDocument::fromText('hi'),
        'model' => 'gpt-5.5',
    ]);

    $response->assertStatus(403);
    expect($response->json('error'))->toBe('model_not_allowed');
    expect($response->json('requested_model'))->toBe('gpt-5.5');
});

it('allows a Free user to pick Ollama when it is configured', function (): void {
    withHostedBilling();

    Queue::fake();
    config()->set('chat.ollama.model', 'qwen3:14b');
    app()->forgetInstance(ModelRegistry::class);

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $workspace->forceFill(['hosted_free_grandfathered_at' => now()])->save();

    AiCreditBalance::query()->updateOrCreate(['workspace_id' => $workspace->getKey()], [
        'credits_remaining' => 100,
        'credits_used' => 0,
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
        'document' => ChatDocument::fromText('hi'),
        'model' => 'ollama',
    ]);

    $response->assertStatus(200);
});

it('rejects an unknown model id with a 422', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;

    AiCreditBalance::query()->updateOrCreate(['workspace_id' => $workspace->getKey()], [
        'credits_remaining' => 100,
        'credits_used' => 0,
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

    $this->actingAs($user)->postJson("/chat/{$conversationId}", [
        'document' => ChatDocument::fromText('hi'),
        'model' => 'not-a-real-model',
    ])->assertStatus(422);
});

function startTrial(Workspace $workspace): void
{
    withHostedBilling();

    $workspace->forceFill(['plan' => Plan::Pro, 'trial_ends_at' => now()->addDays(14)])->save();

    AiCreditBalance::query()->updateOrCreate(['workspace_id' => $workspace->getKey()], [
        'credits_remaining' => 100,
        'credits_used' => 0,
        'period_starts_at' => now()->startOfMonth(),
        'period_ends_at' => now()->endOfMonth(),
    ]);
}

function seedGateConversation(User $user): string
{
    $conversationId = (string) Str::uuid7();

    DB::table('agent_conversations')->insert([
        'id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => (string) $user->getKey(),
        'workspace_id' => $user->currentWorkspace->getKey(),
        'title' => 'test',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $conversationId;
}

it('refuses a premium model during a trial while the workspace holds only sample data', function (): void {
    Queue::fake();
    $user = User::factory()->withPersonalWorkspace()->create();
    startTrial($user->currentWorkspace);
    Company::factory()->create([
        'workspace_id' => $user->currentWorkspace->getKey(),
        'creation_source' => CreationSource::SAMPLE,
    ]);

    $response = $this->actingAs($user)->postJson('/chat/'.seedGateConversation($user), [
        'document' => ChatDocument::fromText('hi'),
        'model' => 'claude-opus-5-5',
    ]);

    $response->assertStatus(403)->assertJson([
        'error' => 'model_not_allowed',
        'message' => 'Premium models unlock after your first subscription payment.',
        'upgrade_available' => false,
        'upgrade_url' => null,
    ]);
    Queue::assertNotPushed(ProcessChatMessage::class);
});

it('keeps the plan refusal for an Enterprise-only model during a locked trial', function (): void {
    Queue::fake();
    $user = User::factory()->withPersonalWorkspace()->create();
    config()->set('chat.models', [
        ChatCatalog::entry(),
        ChatCatalog::entry(['label' => 'Opus 5', 'model' => 'claude-opus-5', 'min_plan' => 'enterprise']),
    ]);
    app()->forgetInstance(ModelRegistry::class);
    startTrial($user->currentWorkspace);

    $response = $this->actingAs($user)->postJson('/chat/'.seedGateConversation($user), [
        'document' => ChatDocument::fromText('hi'),
        'model' => 'claude-opus-5',
    ]);

    $response->assertStatus(403)->assertJson([
        'error' => 'model_not_allowed',
        'message' => 'Opus 5 is not available on the Pro plan.',
    ]);
    Queue::assertNotPushed(ProcessChatMessage::class);
});

it('names no plan when refusing a Pro model to a subscribed workspace without a current plan', function (): void {
    withHostedBilling();
    $user = User::factory()->withPersonalWorkspace()->create();
    config()->set('chat.models', [
        ChatCatalog::entry(),
        ChatCatalog::entry(['label' => 'Opus 5', 'model' => 'claude-opus-5', 'min_plan' => 'pro']),
    ]);
    app()->forgetInstance(ModelRegistry::class);

    $workspace = $user->currentWorkspace;
    $workspace->forceFill(['plan' => Plan::Baseline, 'hosted_free_grandfathered_at' => null])->save();
    $workspace->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_planless_gate',
        'stripe_status' => 'active',
        'stripe_price' => null,
        'quantity' => 1,
    ]);
    expect($workspace->refresh()->currentPlan())->toBeNull();

    $response = $this->actingAs($user)->postJson('/chat/'.seedGateConversation($user), [
        'document' => ChatDocument::fromText('hi'),
        'model' => 'claude-opus-5',
    ]);

    $response->assertStatus(403)->assertJson([
        'error' => 'model_not_allowed',
        'message' => __(':model is not available in this workspace.', ['model' => 'Opus 5']),
        'plan' => null,
        'upgrade_available' => true,
    ]);
    expect($response->json('upgrade_url'))->not->toBeNull();
});

it('keeps premium models locked after the trial workspace creates its own record through chat', function (): void {
    Queue::fake();
    $user = User::factory()->withPersonalWorkspace()->create();
    startTrial($user->currentWorkspace);
    Company::factory()->create([
        'workspace_id' => $user->currentWorkspace->getKey(),
        'creation_source' => CreationSource::CHAT,
    ]);

    $this->actingAs($user)->postJson('/chat/'.seedGateConversation($user), [
        'document' => ChatDocument::fromText('hi'),
        'model' => 'claude-opus-5-5',
    ])->assertForbidden();

    Queue::assertNotPushed(ProcessChatMessage::class);
});

it('runs Auto on a free model for a locked trial even when Auto would pick a premium one', function (): void {
    Queue::fake();
    $user = User::factory()->withPersonalWorkspace()->create();
    useProFirstAutoChain();
    startTrial($user->currentWorkspace);

    $this->actingAs($user)->postJson('/chat/'.seedGateConversation($user), [
        'document' => ChatDocument::fromText('hi'),
    ])->assertOk();

    Queue::assertPushed(
        ProcessChatMessage::class,
        fn (ProcessChatMessage $job): bool => (fn (): array => $this->resolved)->call($job)['id'] === 'claude-sonnet-5',
    );
});

it('falls back to Auto when a locked trial user saved a premium model as their default', function (): void {
    Queue::fake();
    $user = User::factory()->withPersonalWorkspace()->create(['ai_preferences' => ['default_model' => 'claude-opus-5']]);
    useProFirstAutoChain();
    startTrial($user->currentWorkspace);

    $this->actingAs($user)->postJson('/chat/'.seedGateConversation($user), [
        'document' => ChatDocument::fromText('hi'),
    ])->assertOk();

    Queue::assertPushed(
        ProcessChatMessage::class,
        fn (ProcessChatMessage $job): bool => (fn (): array => $this->resolved)->call($job)['id'] === 'claude-sonnet-5',
    );
});

it('keeps premium models for a past-due customer only after a verified payment', function (bool $paid, int $status): void {
    withHostedBilling();
    Queue::fake();
    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $workspace->forceFill(['plan' => Plan::Pro, 'stripe_id' => 'cus_past_due'])->save();
    $workspace->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_past_due',
        'stripe_status' => 'past_due',
        'stripe_price' => 'price_pro_monthly_test',
        'quantity' => 1,
    ]);
    if ($paid) {
        DB::table('paid_subscriptions')->insert(['stripe_id' => 'sub_past_due', 'invoice_id' => 'in_paid', 'paid_at' => now()]);
    }
    AiCreditBalance::query()->updateOrCreate(['workspace_id' => $workspace->getKey()], [
        'credits_remaining' => 100,
        'credits_used' => 0,
        'period_starts_at' => now()->startOfMonth(),
        'period_ends_at' => now()->endOfMonth(),
    ]);

    $this->actingAs($user)->postJson('/chat/'.seedGateConversation($user), [
        'document' => ChatDocument::fromText('hi'),
        'model' => 'claude-opus-5-5',
    ])->assertStatus($status);
})->with(['paid before' => [true, 200], 'never paid' => [false, 403]]);

it('keeps Auto on the premium model for a paid Pro workspace', function (): void {
    withHostedBilling();

    Queue::fake();
    $user = User::factory()->withPersonalWorkspace()->create();
    useProFirstAutoChain();
    $user->currentWorkspace->forceFill(['plan' => Plan::Pro])->save();
    AiCreditBalance::query()->updateOrCreate(['workspace_id' => $user->currentWorkspace->getKey()], [
        'credits_remaining' => 100,
        'credits_used' => 0,
        'period_starts_at' => now()->startOfMonth(),
        'period_ends_at' => now()->endOfMonth(),
    ]);

    $this->actingAs($user)->postJson('/chat/'.seedGateConversation($user), [
        'document' => ChatDocument::fromText('hi'),
    ])->assertOk();

    Queue::assertPushed(
        ProcessChatMessage::class,
        fn (ProcessChatMessage $job): bool => (fn (): array => $this->resolved)->call($job)['id'] === 'claude-opus-5',
    );
});

it('gives a Scale workspace every Pro model and keeps Enterprise-only models locked', function (): void {
    withHostedBilling();

    Queue::fake();
    $user = User::factory()->withPersonalWorkspace()->create();
    config()->set('chat.models', [
        ChatCatalog::entry(),
        ChatCatalog::entry(['label' => 'Opus 5', 'model' => 'claude-opus-5', 'min_plan' => 'pro']),
        ChatCatalog::entry(['label' => 'GPT 5.5 Pro', 'provider' => 'openai', 'model' => 'gpt-5.5-pro', 'min_plan' => 'enterprise']),
    ]);
    app()->forgetInstance(ModelRegistry::class);
    $user->currentWorkspace->forceFill(['plan' => Plan::Scale])->save();
    AiCreditBalance::query()->updateOrCreate(['workspace_id' => $user->currentWorkspace->getKey()], [
        'credits_remaining' => 100,
        'credits_used' => 0,
        'period_starts_at' => now()->startOfMonth(),
        'period_ends_at' => now()->endOfMonth(),
    ]);

    $this->actingAs($user)->postJson('/chat/'.seedGateConversation($user), [
        'document' => ChatDocument::fromText('hi'),
        'model' => 'claude-opus-5',
    ])->assertOk();

    $this->actingAs($user)->postJson('/chat/'.seedGateConversation($user), [
        'document' => ChatDocument::fromText('hi'),
        'model' => 'gpt-5.5-pro',
    ])->assertStatus(403)->assertJson([
        'error' => 'model_not_allowed',
        'message' => 'GPT 5.5 Pro is not available on the Scale plan.',
        'upgrade_available' => false,
    ]);
});

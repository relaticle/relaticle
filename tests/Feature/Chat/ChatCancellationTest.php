<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Relaticle\Chat\Agents\CrmAssistant;
use Relaticle\Chat\Http\Controllers\ChatController;
use Relaticle\Chat\Jobs\ProcessChatMessage;
use Relaticle\Chat\Models\AiCreditBalance;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Queries\ConversationMessagesQuery;
use Relaticle\Chat\Services\CreditService;
use Tests\Helpers\AnthropicSse;
use Tests\Helpers\ChatDocument;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\postJson;

mutates(ChatController::class);

it('marks a conversation as cancelled when cancel endpoint hit', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;

    $conversationId = (string) Str::uuid7();

    DB::table('agent_conversations')->insert([
        'id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => (string) $user->getKey(),
        'workspace_id' => $workspace->getKey(),
        'title' => 'Test conversation',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $cacheKey = "chat:cancel:{$conversationId}";

    expect(Cache::has($cacheKey))->toBeFalse();

    actingAs($user);
    postJson(route('chat.cancel', ['conversationId' => $conversationId]))
        ->assertOk()
        ->assertJson(['cancelled' => true]);

    expect(Cache::get($cacheKey))->toBe((string) $user->getKey());
});

it('returns 404 when another user tries to cancel a conversation', function (): void {
    $userA = User::factory()->withPersonalWorkspace()->create();
    $userB = User::factory()->withPersonalWorkspace()->create();
    $workspaceA = $userA->currentWorkspace;

    AiCreditBalance::updateOrCreate(
        ['workspace_id' => $workspaceA->getKey()],
        ['credits_remaining' => 100, 'period_ends_at' => now()->addMonth()],
    );

    actingAs($userA);
    $response = postJson(route('chat.conversations.create'), [
        'document' => ChatDocument::fromText('hi'),
    ])->assertOk();

    $conversationId = $response->json('conversation_id');

    actingAs($userB);
    postJson(route('chat.cancel', ['conversationId' => $conversationId]))
        ->assertNotFound();

    expect(Cache::has("chat:cancel:{$conversationId}"))->toBeFalse();
});

it('returns 404 when a teammate (same workspace, different user) tries to cancel another user\'s conversation', function (): void {
    $owner = User::factory()->withPersonalWorkspace()->create();
    $workspace = $owner->currentWorkspace;

    $teammate = User::factory()->create();
    $workspace->users()->attach($teammate, ['role' => 'member']);
    $teammate->switchWorkspace($workspace);

    AiCreditBalance::query()->updateOrCreate(['workspace_id' => $workspace->getKey()], [
        'workspace_id' => $workspace->getKey(),
        'credits_remaining' => 100,
        'credits_used' => 0,
        'period_starts_at' => now()->startOfMonth(),
        'period_ends_at' => now()->endOfMonth(),
    ]);

    actingAs($owner);
    $conversationId = postJson(route('chat.conversations.create'), [
        'document' => ChatDocument::fromText('hi'),
    ])->assertOk()->json('conversation_id');

    actingAs($teammate);
    postJson(route('chat.cancel', ['conversationId' => $conversationId]))
        ->assertNotFound();

    expect(Cache::has("chat:cancel:{$conversationId}"))->toBeFalse();
});

it('returns 401 for unauthenticated cancel', function (): void {
    postJson(route('chat.cancel', ['conversationId' => 'x']))
        ->assertUnauthorized();
});

it('settles the reserved minimum (not refund) when a stream is cancelled mid-flight', function (): void {
    withHostedBilling();

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $workspace->forceFill(['hosted_free_grandfathered_at' => now()])->save();
    actingAs($user);

    $conversationId = (string) Str::uuid7();
    DB::table('agent_conversations')->insert([
        'id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => $user->getKey(),
        'workspace_id' => $workspace->getKey(),
        'title' => 'Test conversation',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    AiCreditBalance::query()->updateOrCreate(['workspace_id' => $workspace->getKey()], [
        'workspace_id' => $workspace->getKey(),
        'credits_remaining' => 100,
        'credits_used' => 0,
        'period_starts_at' => now()->startOfMonth(),
        'period_ends_at' => now()->endOfMonth(),
    ]);

    resolve(CreditService::class)->reserveCredit($workspace);

    Cache::put("chat:cancel:{$conversationId}", (string) $user->getKey());

    CrmAssistant::fake(['Some streamed answer.']);

    new ProcessChatMessage(
        user: $user,
        workspace: $workspace,
        message: 'Show me my deals',
        conversationId: $conversationId,
        resolved: ['provider' => 'anthropic', 'model' => 'claude-sonnet-4-6', 'id' => 'claude-sonnet-4-6', 'source' => 'auto'],
        turnId: '01TURNCANCELAAAAAAAAAAAAAA',
    )->handle(resolve(CreditService::class));

    $balance = AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->first();
    expect($balance->credits_used)->toBe(1)
        ->and($balance->credits_remaining)->toBe(99)
        ->and(DB::table('agent_conversation_messages')->where('conversation_id', $conversationId)->where('role', 'assistant')->value('content'))
        ->toBe('Some streamed answer.');
});

/**
 * @param  list<string>  $steps
 * @return array<string, mixed>
 */
function replyAfterStopDuringFirstStep(array $steps): array
{
    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    actingAs($user);

    $conversationId = (string) Str::uuid7();
    DB::table('agent_conversations')->insert([
        'id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => $user->getKey(),
        'workspace_id' => $workspace->getKey(),
        'title' => 'Test conversation',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $responses = Http::sequence();

    foreach ($steps as $step) {
        $responses->push($step, 200, ['Content-Type' => 'text/event-stream']);
    }

    Http::fake(['api.anthropic.com/*' => $responses]);
    Queue::fake();
    Cache::put("chat:cancel:{$conversationId}", (string) $user->getKey());

    new ProcessChatMessage(
        user: $user,
        workspace: $workspace,
        message: 'Check my pipeline, then add Acme',
        conversationId: $conversationId,
        resolved: ['provider' => 'anthropic', 'model' => 'claude-sonnet-5-5', 'id' => 'claude-sonnet-5-5', 'source' => 'explicit'],
        turnId: (string) Str::ulid(),
    )->handle(resolve(CreditService::class));

    return collect(resolve(ConversationMessagesQuery::class)->get($user, $conversationId))->sole('role', 'assistant');
}

it('asks the model for no further step and proposes nothing more once the user stops the reply', function (): void {
    $reply = replyAfterStopDuringFirstStep([
        AnthropicSse::toolUseStep('GetCrmSummaryTool'),
        AnthropicSse::toolUseStepWithInput('CreateCompanyTool', ['records' => [['name' => 'Acme']]]),
        AnthropicSse::reply('Please review.', 'claude-sonnet-5-5'),
    ]);

    Http::assertSentCount(1);

    expect(PendingAction::query()->count())->toBe(0)
        ->and($reply['content'])->toContain('Cancelled.')
        ->and($reply['tools'])->toHaveCount(1);
});

it('keeps the proposal card when the user stops the reply during the step that made it', function (): void {
    $reply = replyAfterStopDuringFirstStep([
        AnthropicSse::toolUseStepWithInput('CreateCompanyTool', ['records' => [['name' => 'Acme']]]),
        AnthropicSse::reply('Please review.', 'claude-sonnet-5-5'),
    ]);

    Http::assertSentCount(1);

    expect($reply['pending_actions'])->toHaveCount(1)
        ->and($reply['pending_actions'][0]['status'])->toBe('pending')
        ->and($reply['pending_actions'][0]['pending_action_id'])->toBe((string) PendingAction::query()->sole()->getKey());
});

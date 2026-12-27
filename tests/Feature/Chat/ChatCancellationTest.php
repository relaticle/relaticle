<?php

declare(strict_types=1);

use App\Models\User;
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
use Relaticle\Chat\Support\TurnPresence;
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

    TurnPresence::begin($conversationId, turnId: 'turn-running', message: 'hi');

    actingAs($user);
    postJson(route('chat.cancel', ['conversationId' => $conversationId]))
        ->assertOk()
        ->assertJson(['cancelled' => true]);

    expect(TurnPresence::pullStop('turn-running'))->toBeTrue();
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

    TurnPresence::begin($conversationId, turnId: 'turn-running', message: 'hi');

    actingAs($userB);
    postJson(route('chat.cancel', ['conversationId' => $conversationId]))
        ->assertNotFound();

    expect(TurnPresence::pullStop('turn-running'))->toBeFalse();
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

    TurnPresence::begin($conversationId, turnId: 'turn-running', message: 'hi');

    actingAs($teammate);
    postJson(route('chat.cancel', ['conversationId' => $conversationId]))
        ->assertNotFound();

    expect(TurnPresence::pullStop('turn-running'))->toBeFalse();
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

    TurnPresence::begin($conversationId, turnId: '01TURNCANCELAAAAAAAAAAAAAA', message: 'Show me my deals');
    TurnPresence::requestStop($conversationId);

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
 * @return array{User, string}
 */
function stoppableConversation(): array
{
    $user = User::factory()->withPersonalWorkspace()->create();
    actingAs($user);

    $conversationId = (string) Str::uuid7();
    DB::table('agent_conversations')->insert([
        'id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => $user->getKey(),
        'workspace_id' => $user->currentWorkspace->getKey(),
        'title' => 'Test conversation',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return [$user, $conversationId];
}

/**
 * @param  list<string>  $steps
 * @return array<string, mixed>
 */
function replyFromTurn(User $user, string $conversationId, string $turnId, array $steps): array
{
    $responses = Http::sequence();

    foreach ($steps as $step) {
        $responses->push($step, 200, ['Content-Type' => 'text/event-stream']);
    }

    Http::fake(['api.anthropic.com/*' => $responses]);
    Queue::fake();

    new ProcessChatMessage(
        user: $user,
        workspace: $user->currentWorkspace,
        message: 'Check my pipeline, then add Acme',
        conversationId: $conversationId,
        resolved: ['provider' => 'anthropic', 'model' => 'claude-sonnet-5-5', 'id' => 'claude-sonnet-5-5', 'source' => 'explicit'],
        turnId: $turnId,
    )->handle(resolve(CreditService::class));

    return collect(resolve(ConversationMessagesQuery::class)->get($user, $conversationId))->sole('role', 'assistant');
}

it('asks the model for no further step and proposes nothing more once the user stops the reply', function (): void {
    [$user, $conversationId] = stoppableConversation();
    TurnPresence::begin($conversationId, turnId: 'turn-stopped', message: 'Check my pipeline, then add Acme');
    postJson(route('chat.cancel', ['conversationId' => $conversationId]))->assertExactJson(['cancelled' => true]);

    $reply = replyFromTurn($user, $conversationId, 'turn-stopped', [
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
    [$user, $conversationId] = stoppableConversation();
    TurnPresence::begin($conversationId, turnId: 'turn-stopped', message: 'Add Acme');
    postJson(route('chat.cancel', ['conversationId' => $conversationId]));

    $reply = replyFromTurn($user, $conversationId, 'turn-stopped', [
        AnthropicSse::toolUseStepWithInput('CreateCompanyTool', ['records' => [['name' => 'Acme']]]),
        AnthropicSse::reply('Please review.', 'claude-sonnet-5-5'),
    ]);

    Http::assertSentCount(1);

    expect($reply['pending_actions'])->toHaveCount(1)
        ->and($reply['pending_actions'][0]['status'])->toBe('pending')
        ->and($reply['pending_actions'][0]['pending_action_id'])->toBe((string) PendingAction::query()->sole()->getKey());
});

it('leaves the next reply alone when Stop lands as the previous one ends', function (bool $afterItEnded): void {
    [$user, $conversationId] = stoppableConversation();
    TurnPresence::begin($conversationId, turnId: 'turn-ending', message: 'How is my pipeline?');

    if ($afterItEnded) {
        TurnPresence::clear($conversationId, 'turn-ending');
    }

    postJson(route('chat.cancel', ['conversationId' => $conversationId]))->assertExactJson(['cancelled' => ! $afterItEnded]);

    TurnPresence::begin($conversationId, turnId: 'turn-next', message: 'Check my pipeline');

    $reply = replyFromTurn($user, $conversationId, 'turn-next', [
        AnthropicSse::toolUseStep('GetCrmSummaryTool'),
        AnthropicSse::reply('Your pipeline is healthy.', 'claude-sonnet-5-5'),
    ]);

    Http::assertSentCount(2);

    expect($reply['content'])->toContain('Your pipeline is healthy.');
})->with(['just before it ends' => false, 'just after it ended' => true]);

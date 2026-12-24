<?php

declare(strict_types=1);

use App\Enums\Plan;
use App\Features\Billing;
use App\Models\User;
use App\Models\Workspace;
use App\Services\SelfHostedEntitlements;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Ai\Contracts\ConversationStore;
use Laravel\Pennant\Feature;
use Relaticle\Chat\Enums\AiCreditType;
use Relaticle\Chat\Enums\MessageOrigin;
use Relaticle\Chat\Enums\WebTool;
use Relaticle\Chat\Jobs\ProcessChatMessage;
use Relaticle\Chat\Models\AiCreditBalance;
use Relaticle\Chat\Models\AiCreditTransaction;
use Relaticle\Chat\Queries\ConversationMessagesQuery;
use Relaticle\Chat\Services\CreditService;
use Relaticle\Chat\Services\ModelRegistry;
use Relaticle\Chat\Support\TurnPresence;
use Relaticle\Chat\Support\WebSources;
use Relaticle\Cloud\Entitlements\PlanEntitlements;
use Tests\Helpers\AnthropicSse;
use Tests\Helpers\OpenAiSse;

mutates(ProcessChatMessage::class, CreditService::class, WebTool::class, WebSources::class, SelfHostedEntitlements::class, PlanEntitlements::class);

it('refunds the reservation when a job fails without ever streaming', function (): void {
    withHostedBilling();

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    AiCreditBalance::query()->where('workspace_id', $workspace->getKey())
        ->update(['credits_remaining' => 100, 'credits_used' => 0]);

    DB::table('agent_conversations')->insert([
        'id' => 'c-1',
        'participant_type' => 'user',
        'participant_id' => $user->getKey(),
        'workspace_id' => $workspace->getKey(),
        'title' => 'Test conversation',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    resolve(CreditService::class)->reserveCredit($workspace); // used 1

    $job = new ProcessChatMessage(
        user: $user, workspace: $workspace, message: 'hi', conversationId: 'c-1',
        resolved: ['provider' => null, 'model' => 'auto', 'id' => null, 'source' => 'auto'], turnId: '01TURNFAILAAAAAAAAAAAAAAAA',
    );
    $job->failed(new RuntimeException('timeout'));

    $balance = AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->first();

    // Nothing streamed, so no provider was ever called and the turn cost nothing.
    expect($balance->credits_used)->toBe(0)
        ->and($balance->credits_remaining)->toBe(100);
});

it('settles the reserved minimum when the turn already streamed before failing', function (): void {
    withHostedBilling();

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $workspace->forceFill(['plan' => Plan::Pro])->save();
    AiCreditBalance::query()->where('workspace_id', $workspace->getKey())
        ->update(['credits_remaining' => 100, 'credits_used' => 0]);

    DB::table('agent_conversations')->insert([
        'id' => 'c-2',
        'participant_type' => 'user',
        'participant_id' => $user->getKey(),
        'workspace_id' => $workspace->getKey(),
        'title' => 'Test conversation',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $turnId = '01TURNSTREAMEDAAAAAAAAAAAA';
    expect(resolve(CreditService::class)->reserveCredit(
        $workspace,
        reservationKey: "reserve-{$turnId}",
        conversationId: 'c-2',
        userId: (string) $user->getKey(),
    ))->toBeTrue();

    // A real turn that reaches the provider, emits, and then dies. Setting the
    // private flag by reflection instead would manufacture the exact state under
    // test: nothing would then prove a live stream ever sets it, and a refactor
    // that stopped setting it would silently refund every turn the provider had
    // already billed us for, with this test still green.
    AnthropicSse::fake(AnthropicSse::streamedThenError('Working on it'));
    Queue::fake();

    $job = new ProcessChatMessage(
        user: $user, workspace: $workspace, message: 'hi', conversationId: 'c-2',
        resolved: ['provider' => 'anthropic', 'model' => 'claude-sonnet-4-6', 'id' => 'claude-sonnet-4-6', 'source' => 'auto'],
        turnId: $turnId,
    );

    try {
        $job->handle(resolve(CreditService::class));
    } catch (Throwable) {
        // The turn dying mid-stream is the premise; what it is billed is the subject.
    }

    $job->failed(new RuntimeException('died mid-stream'));

    $balance = AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->first();
    expect($balance->credits_used)->toBe(1)
        ->and($balance->credits_remaining)->toBe(99);
});

/**
 * The production path, not the in-memory one. The queue never calls failed() on
 * the object that ran handle(): CallQueuedHandler::failed() rebuilds the command
 * from the ORIGINAL dispatch payload (getCommand($data)), so every private flag
 * is back at its dispatch-time value. A test that keeps the same instance across
 * handle() and failed() therefore asserts a state production never reaches.
 */
it('bills a turn that streamed even though the queue hands failed() a fresh instance', function (): void {
    withHostedBilling();

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $workspace->forceFill(['plan' => Plan::Pro])->save();
    AiCreditBalance::query()->where('workspace_id', $workspace->getKey())
        ->update(['credits_remaining' => 100, 'credits_used' => 0]);

    DB::table('agent_conversations')->insert([
        'id' => 'c-3',
        'participant_type' => 'user',
        'participant_id' => $user->getKey(),
        'workspace_id' => $workspace->getKey(),
        'title' => 'Test conversation',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $turnId = '01TURNFRESHINSTANCEAAAAAAA';
    expect(resolve(CreditService::class)->reserveCredit(
        $workspace,
        reservationKey: "reserve-{$turnId}",
        conversationId: 'c-3',
        userId: (string) $user->getKey(),
    ))->toBeTrue();

    AnthropicSse::fake(AnthropicSse::streamedThenError('Working on it'));
    Queue::fake();

    $job = new ProcessChatMessage(
        user: $user, workspace: $workspace, message: 'hi', conversationId: 'c-3',
        resolved: ['provider' => 'anthropic', 'model' => 'claude-sonnet-4-6', 'id' => 'claude-sonnet-4-6', 'source' => 'auto'],
        turnId: $turnId,
    );

    // What the worker actually holds: the payload as it was queued.
    $queued = serialize($job);

    try {
        $job->handle(resolve(CreditService::class));
    } catch (Throwable) {
        // Premise.
    }

    // What CallQueuedHandler::failed() actually calls it on.
    $fromPayload = unserialize($queued);
    $fromPayload->failed(new RuntimeException('died mid-stream'));

    $balance = AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->first();

    expect($balance->credits_used)->toBe(1, 'a turn the provider already billed was refunded')
        ->and($balance->credits_remaining)->toBe(99);
});

it('settles a completed turn on the model it requested and the uncached input tokens', function (): void {
    withHostedBilling();

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $workspace->forceFill(['plan' => Plan::Pro])->save();
    AiCreditBalance::query()->where('workspace_id', $workspace->getKey())
        ->update(['credits_remaining' => 100, 'credits_used' => 0]);

    DB::table('agent_conversations')->insert([
        'id' => 'c-4',
        'participant_type' => 'user',
        'participant_id' => $user->getKey(),
        'workspace_id' => $workspace->getKey(),
        'title' => 'Test conversation',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $turnId = '01TURNSETTLEDAAAAAAAAAAAAA';
    resolve(CreditService::class)->reserveCredit(
        $workspace,
        reservationKey: "reserve-{$turnId}",
        conversationId: 'c-4',
        userId: (string) $user->getKey(),
    );

    AnthropicSse::fake(AnthropicSse::reply('Your pipeline holds three deals.', 'claude-opus-5-20260301'));
    Queue::fake();

    (new ProcessChatMessage(
        user: $user, workspace: $workspace, message: 'How is my pipeline?', conversationId: 'c-4',
        resolved: ['provider' => 'anthropic', 'model' => 'claude-opus-5', 'id' => 'claude-opus-5', 'source' => 'explicit'],
        turnId: $turnId,
    ))->handle(resolve(CreditService::class));

    $settlement = AiCreditTransaction::query()
        ->where('workspace_id', $workspace->getKey())
        ->where('model', '!=', 'system')
        ->sole();

    expect($settlement->model)->toBe('claude-opus-5')
        ->and($settlement->credits_charged)->toBe(3)
        ->and($settlement->input_tokens)->toBe(40)
        ->and($settlement->output_tokens)->toBe(12);
});

/** @return array{0: User, 1: Workspace, 2: int} */
function selfHostedReservedTurn(string $conversationId, string $turnId): array
{
    Feature::define(Billing::class, false);

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    AiCreditBalance::query()->where('workspace_id', $workspace->getKey())
        ->update(['credits_remaining' => 100, 'credits_used' => 0]);

    DB::table('agent_conversations')->insert([
        'id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => $user->getKey(),
        'workspace_id' => $workspace->getKey(),
        'title' => 'Test conversation',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    resolve(CreditService::class)->reserveCredit(
        $workspace,
        reservationKey: "reserve-{$turnId}",
        conversationId: $conversationId,
        userId: (string) $user->getKey(),
    );

    return [$user, $workspace, AiCreditTransaction::query()->where('workspace_id', $workspace->getKey())->count()];
}

function expectNothingMetered(Workspace $workspace, int $ledgerRowsBefore): void
{
    expect(AiCreditTransaction::query()->where('workspace_id', $workspace->getKey())->count())->toBe($ledgerRowsBefore)
        ->and(AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->value('credits_remaining'))->toBe(100)
        ->and(AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->value('credits_used'))->toBe(0);
}

it('writes no ledger rows when a self-hosted turn completes', function (): void {
    $turnId = '01TURNSELFHOSTEDAAAAAAAAAA';
    [$user, $workspace, $ledgerRowsBefore] = selfHostedReservedTurn('c-sh', $turnId);

    AnthropicSse::fake(AnthropicSse::reply('Your pipeline holds three deals.', 'claude-opus-5-20260301'));
    Queue::fake();

    (new ProcessChatMessage(
        user: $user, workspace: $workspace, message: 'How is my pipeline?', conversationId: 'c-sh',
        resolved: ['provider' => 'anthropic', 'model' => 'claude-opus-5', 'id' => 'claude-opus-5', 'source' => 'explicit'],
        turnId: $turnId,
    ))->handle(resolve(CreditService::class));

    expectNothingMetered($workspace, $ledgerRowsBefore);
});

it('writes no ledger rows when a self-hosted turn is cancelled', function (): void {
    $turnId = '01TURNSELFHOSTEDCANCELAAAA';
    [$user, $workspace, $ledgerRowsBefore] = selfHostedReservedTurn('c-sh-cancel', $turnId);

    AnthropicSse::fake(AnthropicSse::reply('Three deals.', 'claude-opus-5-20260301'));
    Queue::fake();
    TurnPresence::begin('c-sh-cancel', turnId: $turnId, message: 'How is my pipeline?');
    TurnPresence::requestStop('c-sh-cancel');

    (new ProcessChatMessage(
        user: $user, workspace: $workspace, message: 'How is my pipeline?', conversationId: 'c-sh-cancel',
        resolved: ['provider' => 'anthropic', 'model' => 'claude-opus-5', 'id' => 'claude-opus-5', 'source' => 'explicit'],
        turnId: $turnId,
    ))->handle(resolve(CreditService::class));

    expectNothingMetered($workspace, $ledgerRowsBefore);
});

it('writes no ledger rows when a self-hosted turn dies after streaming', function (): void {
    $turnId = '01TURNSELFHOSTEDSTREAMAAA';
    [$user, $workspace, $ledgerRowsBefore] = selfHostedReservedTurn('c-sh-stream', $turnId);

    AnthropicSse::fake(AnthropicSse::streamedThenError('Working on it'));
    Queue::fake();

    $job = new ProcessChatMessage(
        user: $user, workspace: $workspace, message: 'hi', conversationId: 'c-sh-stream',
        resolved: ['provider' => 'anthropic', 'model' => 'claude-sonnet-4-6', 'id' => 'claude-sonnet-4-6', 'source' => 'auto'],
        turnId: $turnId,
    );
    $queued = serialize($job);

    expect(fn () => $job->handle(resolve(CreditService::class)))->toThrow(RuntimeException::class);

    unserialize($queued)->failed(new RuntimeException('died mid-stream'));

    expectNothingMetered($workspace, $ledgerRowsBefore);
});

it('records a cancelled turn on the model it streamed and still charges one credit', function (): void {
    withHostedBilling();

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $workspace->forceFill(['plan' => Plan::Pro])->save();
    AiCreditBalance::query()->where('workspace_id', $workspace->getKey())
        ->update(['credits_remaining' => 100, 'credits_used' => 0]);

    DB::table('agent_conversations')->insert([
        'id' => 'c-6',
        'participant_type' => 'user',
        'participant_id' => $user->getKey(),
        'workspace_id' => $workspace->getKey(),
        'title' => 'Test conversation',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $turnId = '01TURNCANCELLEDAAAAAAAAAAA';
    resolve(CreditService::class)->reserveCredit(
        $workspace,
        reservationKey: "reserve-{$turnId}",
        conversationId: 'c-6',
        userId: (string) $user->getKey(),
    );

    AnthropicSse::fake(AnthropicSse::reply('Three deals.', 'claude-opus-5-20260301'));
    Queue::fake();
    TurnPresence::begin('c-6', turnId: $turnId, message: 'How is my pipeline?');
    TurnPresence::requestStop('c-6');

    (new ProcessChatMessage(
        user: $user, workspace: $workspace, message: 'How is my pipeline?', conversationId: 'c-6',
        resolved: ['provider' => 'anthropic', 'model' => 'claude-opus-5', 'id' => 'claude-opus-5', 'source' => 'explicit'],
        turnId: $turnId,
    ))->handle(resolve(CreditService::class));

    $settlement = AiCreditTransaction::query()
        ->where('workspace_id', $workspace->getKey())
        ->where('idempotency_key', "resolve-{$turnId}")
        ->sole();

    expect($settlement->model)->toBe('claude-opus-5')
        ->and($settlement->credits_charged)->toBe(1)
        ->and($settlement->input_tokens)->toBe(40)
        ->and($settlement->output_tokens)->toBe(12)
        ->and($settlement->metadata['reason'])->toBe('cancelled');
});

it('records a turn that died from a provider error as incomplete', function (): void {
    withHostedBilling();

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $workspace->forceFill(['plan' => Plan::Pro])->save();
    AiCreditBalance::query()->where('workspace_id', $workspace->getKey())
        ->update(['credits_remaining' => 100, 'credits_used' => 0]);

    DB::table('agent_conversations')->insert([
        'id' => 'c-7',
        'participant_type' => 'user',
        'participant_id' => $user->getKey(),
        'workspace_id' => $workspace->getKey(),
        'title' => 'Test conversation',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $turnId = '01TURNERRORAAAAAAAAAAAAAAA';
    resolve(CreditService::class)->reserveCredit(
        $workspace,
        reservationKey: "reserve-{$turnId}",
        conversationId: 'c-7',
        userId: (string) $user->getKey(),
    );

    AnthropicSse::fake(AnthropicSse::streamedThenError('Partial answer'));
    Queue::fake();

    expect(fn () => (new ProcessChatMessage(
        user: $user, workspace: $workspace, message: 'How is my pipeline?', conversationId: 'c-7',
        resolved: ['provider' => 'anthropic', 'model' => 'claude-opus-5', 'id' => 'claude-opus-5', 'source' => 'explicit'],
        turnId: $turnId,
    ))->handle(resolve(CreditService::class)))->toThrow(RuntimeException::class);

    $settlement = AiCreditTransaction::query()
        ->where('workspace_id', $workspace->getKey())
        ->where('idempotency_key', "resolve-{$turnId}")
        ->sole();

    expect($settlement->model)->toBe('incomplete');
});

it('refunds a blank reply to a turn nobody typed without acknowledging it', function (MessageOrigin $origin): void {
    withHostedBilling();

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $workspace->forceFill(['plan' => Plan::Pro])->save();
    AiCreditBalance::query()->where('workspace_id', $workspace->getKey())
        ->update(['credits_remaining' => 100, 'credits_used' => 0]);

    DB::table('agent_conversations')->insert([
        'id' => 'c-11',
        'participant_type' => 'user',
        'participant_id' => $user->getKey(),
        'workspace_id' => $workspace->getKey(),
        'title' => 'Test conversation',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $turnId = '01TURNBLANKUNTYPEDAAAAAAAA';
    resolve(CreditService::class)->reserveCredit(
        $workspace,
        reservationKey: "reserve-{$turnId}",
        conversationId: 'c-11',
        userId: (string) $user->getKey(),
    );

    AnthropicSse::fake(AnthropicSse::reply('', 'claude-sonnet-5'));
    Queue::fake();

    (new ProcessChatMessage(
        user: $user, workspace: $workspace, message: 'The proposal was approved.', conversationId: 'c-11',
        resolved: ['provider' => 'anthropic', 'model' => 'claude-sonnet-5', 'id' => 'claude-sonnet-5', 'source' => 'auto'],
        turnId: $turnId,
        origin: $origin,
    ))->handle(resolve(CreditService::class));

    $resolution = AiCreditTransaction::query()
        ->where('workspace_id', $workspace->getKey())
        ->where('idempotency_key', "resolve-{$turnId}")
        ->sole();

    $assistant = DB::table('agent_conversation_messages')
        ->where('conversation_id', 'c-11')
        ->where('role', 'assistant')
        ->sole();

    expect($resolution->type)->toBe(AiCreditType::Refund)
        ->and($resolution->metadata['cause'])->toBe('blank_reply')
        ->and($assistant->content)->toBe('');
})->with([MessageOrigin::Resume, MessageOrigin::Greeting, MessageOrigin::DataArrived]);

it('refunds a turn that ends with no text and no tool call and stores an acknowledgement', function (): void {
    withHostedBilling();

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $workspace->forceFill(['plan' => Plan::Pro])->save();
    AiCreditBalance::query()->where('workspace_id', $workspace->getKey())
        ->update(['credits_remaining' => 100, 'credits_used' => 0]);

    DB::table('agent_conversations')->insert([
        'id' => 'c-8',
        'participant_type' => 'user',
        'participant_id' => $user->getKey(),
        'workspace_id' => $workspace->getKey(),
        'title' => 'Test conversation',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $turnId = '01TURNBLANKAAAAAAAAAAAAAAA';
    resolve(CreditService::class)->reserveCredit(
        $workspace,
        reservationKey: "reserve-{$turnId}",
        conversationId: 'c-8',
        userId: (string) $user->getKey(),
    );

    AnthropicSse::fake(AnthropicSse::reply('', 'claude-sonnet-5'));
    Queue::fake();

    (new ProcessChatMessage(
        user: $user, workspace: $workspace, message: 'Here is part one of my notes.', conversationId: 'c-8',
        resolved: ['provider' => 'anthropic', 'model' => 'claude-sonnet-5', 'id' => 'claude-sonnet-5', 'source' => 'explicit'],
        turnId: $turnId,
    ))->handle(resolve(CreditService::class));

    $acknowledgement = __('This reply came back empty, so nothing was changed. Ask again, or carry on.');

    $resolution = AiCreditTransaction::query()
        ->where('workspace_id', $workspace->getKey())
        ->where('idempotency_key', "resolve-{$turnId}")
        ->sole();

    $balance = AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->first();

    $assistant = DB::table('agent_conversation_messages')
        ->where('conversation_id', 'c-8')
        ->where('role', 'assistant')
        ->sole();

    expect($resolution->type)->toBe(AiCreditType::Refund)
        ->and($resolution->metadata['cause'])->toBe('blank_reply')
        ->and($balance->credits_remaining)->toBe(100)
        ->and($balance->credits_used)->toBe(0)
        ->and($assistant->content)->toBe($acknowledgement)
        ->and(json_decode((string) $assistant->steps, true)[0]['content'])->toBe($acknowledgement)
        ->and(json_decode((string) $assistant->document, true)['content'][0]['content'][0]['text'])->toBe($acknowledgement)
        ->and(resolve(ConversationStore::class)->getLatestConversationMessages('c-8', 100)->last()->content)->toBe($acknowledgement);
});

it('still bills a turn that called a tool and wrote no text', function (): void {
    withHostedBilling();

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $workspace->forceFill(['plan' => Plan::Pro])->save();
    AiCreditBalance::query()->where('workspace_id', $workspace->getKey())
        ->update(['credits_remaining' => 100, 'credits_used' => 0]);

    DB::table('agent_conversations')->insert([
        'id' => 'c-9',
        'participant_type' => 'user',
        'participant_id' => $user->getKey(),
        'workspace_id' => $workspace->getKey(),
        'title' => 'Test conversation',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $turnId = '01TURNTOOLONLYAAAAAAAAAAAA';
    resolve(CreditService::class)->reserveCredit(
        $workspace,
        reservationKey: "reserve-{$turnId}",
        conversationId: 'c-9',
        userId: (string) $user->getKey(),
    );

    Http::fake([
        'api.anthropic.com/*' => Http::sequence()
            ->push(AnthropicSse::toolUseStep('GetCrmSummaryTool'), 200, ['Content-Type' => 'text/event-stream'])
            ->push(AnthropicSse::reply('', 'claude-sonnet-5'), 200, ['Content-Type' => 'text/event-stream']),
    ]);
    Queue::fake();

    (new ProcessChatMessage(
        user: $user, workspace: $workspace, message: 'How is my pipeline?', conversationId: 'c-9',
        resolved: ['provider' => 'anthropic', 'model' => 'claude-sonnet-5', 'id' => 'claude-sonnet-5', 'source' => 'explicit'],
        turnId: $turnId,
    ))->handle(resolve(CreditService::class));

    $resolution = AiCreditTransaction::query()
        ->where('workspace_id', $workspace->getKey())
        ->where('idempotency_key', "resolve-{$turnId}")
        ->sole();

    expect($resolution->type)->toBe(AiCreditType::Chat)
        ->and($resolution->credits_charged)->toBe(2)
        ->and(DB::table('agent_conversation_messages')->where('conversation_id', 'c-9')->where('role', 'assistant')->value('content'))->toBe('');
});

function settleWebResearchTurn(string $provider, string $model, string $conversationId, string $turnId): AiCreditTransaction
{
    withHostedBilling();

    $user = User::factory()->withPersonalWorkspace()->create(['ai_preferences' => ['web_search' => 'allow']]);
    $workspace = $user->currentWorkspace;
    $workspace->forceFill(['plan' => Plan::Pro])->save();
    AiCreditBalance::query()->where('workspace_id', $workspace->getKey())
        ->update(['credits_remaining' => 100, 'credits_used' => 0]);

    DB::table('agent_conversations')->insert([
        'id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => $user->getKey(),
        'workspace_id' => $workspace->getKey(),
        'title' => 'Test conversation',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    resolve(CreditService::class)->reserveCredit(
        $workspace,
        reservationKey: "reserve-{$turnId}",
        conversationId: $conversationId,
        userId: (string) $user->getKey(),
    );
    Queue::fake();

    (new ProcessChatMessage(
        user: $user, workspace: $workspace, message: 'Research Filaforms', conversationId: $conversationId,
        resolved: ['provider' => $provider, 'model' => $model, 'id' => $model, 'source' => 'explicit'],
        turnId: $turnId,
    ))->handle(resolve(CreditService::class));

    return AiCreditTransaction::query()
        ->where('workspace_id', $workspace->getKey())
        ->where('idempotency_key', "resolve-{$turnId}")
        ->sole();
}

it('records the prompt, cache-read and cache-write tokens of a settled turn on the ledger', function (): void {
    AnthropicSse::fake(AnthropicSse::reply('Three deals.', 'claude-sonnet-5'));

    $resolution = settleWebResearchTurn('anthropic', 'claude-sonnet-5', 'c-tokens-1', '01TURNTOKENSAAAAAAAAAAAAAA');

    expect($resolution->metadata['tokens'])->toBe(['prompt' => 1240, 'cache_read' => 1000, 'cache_write' => 200])
        ->and($resolution->input_tokens)->toBe(40)
        ->and($resolution->output_tokens)->toBe(12);
});

it('charges 2 credits per web search', function (): void {
    AnthropicSse::fake(AnthropicSse::webResearchReply(
        ['filaforms', 'filaforms pricing', 'filaforms founder'],
        'Filaforms builds forms for Filament.',
        'https://filaforms.com',
        'Filaforms',
    ));

    $resolution = settleWebResearchTurn('anthropic', 'claude-sonnet-5', 'c-web-1', '01TURNWEBSEARCHAAAAAAAAAAA');

    expect($resolution->type)->toBe(AiCreditType::Chat)
        ->and($resolution->credits_charged)->toBe(7)
        ->and($resolution->metadata['web_searches_count'])->toBe(3);
});

it('charges one OpenAI web search once and reads a find in page as a page read', function (): void {
    OpenAiSse::fake(OpenAiSse::webResearchReply(
        [['type' => 'search', 'value' => 'filaforms'], ['type' => 'open_page', 'value' => 'https://filaforms.com'], ['type' => 'find_in_page', 'value' => 'https://filaforms.com']],
        'Filaforms builds forms for Filament.',
        'https://filaforms.com',
        'Filaforms',
    ));
    $modelAndFetchCost = (int) ceil(resolve(ModelRegistry::class)->multiplierFor('gpt-5.5') + 2 * config('chat.tool_call_credit_bonus'));

    $resolution = settleWebResearchTurn('openai', 'gpt-5.5', 'c-web-2', '01TURNWEBOPENAIAAAAAAAAAAA');

    expect($modelAndFetchCost)->toBe(3)
        ->and($resolution->credits_charged)->toBe($modelAndFetchCost + 2)
        ->and($resolution->metadata['web_searches_count'])->toBe(1)
        ->and($resolution->metadata['tool_calls_count'])->toBe(2);
});

it('does not charge a web fetch as a search', function (): void {
    AnthropicSse::fake(AnthropicSse::webResearchReply(
        ['filaforms'],
        'Filaforms builds forms for Filament.',
        'https://filaforms.com',
        'Filaforms',
        ['https://filaforms.com/pricing', 'https://filaforms.com/about'],
    ));

    $resolution = settleWebResearchTurn('anthropic', 'claude-sonnet-5', 'c-web-3', '01TURNWEBFETCHAAAAAAAAAAAA');

    expect($resolution->credits_charged)->toBe(4)
        ->and($resolution->metadata['web_searches_count'])->toBe(1)
        ->and($resolution->metadata['tool_calls_count'])->toBe(2);
});

it('charges an OpenAI search once when both of its completions carry the action', function (): void {
    OpenAiSse::fake(OpenAiSse::webResearchReply(
        [['type' => 'search', 'value' => 'filaforms']],
        'Filaforms builds forms for Filament.',
        'https://filaforms.com',
        'Filaforms',
        actionOnEveryCompletion: true,
    ));
    $modelCost = (int) ceil(resolve(ModelRegistry::class)->multiplierFor('gpt-5.5'));

    $resolution = settleWebResearchTurn('openai', 'gpt-5.5', 'c-web-4', '01TURNWEBDEDUPEAAAAAAAAAAA');

    expect($resolution->credits_charged)->toBe($modelCost + 2)
        ->and($resolution->metadata['web_searches_count'])->toBe(1);
});

it('bills web research that stopped before writing any text', function (): void {
    AnthropicSse::fake(AnthropicSse::webResearchReply(
        ['filaforms', 'filaforms pricing'],
        '',
        'https://filaforms.com',
        'Filaforms',
        stopReason: 'max_tokens',
    ));

    $resolution = settleWebResearchTurn('anthropic', 'claude-sonnet-5', 'c-web-5', '01TURNWEBBLANKAAAAAAAAAAAA');

    expect($resolution->type)->toBe(AiCreditType::Chat)
        ->and($resolution->credits_charged)->toBe(5)
        ->and($resolution->metadata['web_searches_count'])->toBe(2)
        ->and(DB::table('agent_conversation_messages')->where('conversation_id', 'c-web-5')->where('role', 'assistant')->value('content'))
        ->toBe('This reply ran out of room before it said anything. Ask again, or ask for a shorter answer.');
});

it('refunds a blank turn and stores copy chosen by how the model stopped', function (string $reply, string $stopReason, string $expected): void {
    withHostedBilling();

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $workspace->forceFill(['plan' => Plan::Pro])->save();
    AiCreditBalance::query()->where('workspace_id', $workspace->getKey())
        ->update(['credits_remaining' => 100, 'credits_used' => 0]);

    DB::table('agent_conversations')->insert([
        'id' => 'c-10',
        'participant_type' => 'user',
        'participant_id' => $user->getKey(),
        'workspace_id' => $workspace->getKey(),
        'title' => 'Test conversation',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $turnId = '01TURNBLANKREASONAAAAAAAAA';
    resolve(CreditService::class)->reserveCredit(
        $workspace,
        reservationKey: "reserve-{$turnId}",
        conversationId: 'c-10',
        userId: (string) $user->getKey(),
    );

    AnthropicSse::fake(AnthropicSse::reply($reply, 'claude-sonnet-5', $stopReason));
    Queue::fake();

    (new ProcessChatMessage(
        user: $user, workspace: $workspace, message: 'Summarise everything.', conversationId: 'c-10',
        resolved: ['provider' => 'anthropic', 'model' => 'claude-sonnet-5', 'id' => 'claude-sonnet-5', 'source' => 'explicit'],
        turnId: $turnId,
    ))->handle(resolve(CreditService::class));

    $resolution = AiCreditTransaction::query()
        ->where('workspace_id', $workspace->getKey())
        ->where('idempotency_key', "resolve-{$turnId}")
        ->sole();

    $assistant = DB::table('agent_conversation_messages')
        ->where('conversation_id', 'c-10')
        ->where('role', 'assistant')
        ->sole();

    expect($resolution->type)->toBe(AiCreditType::Refund)
        ->and($resolution->metadata['cause'])->toBe('blank_reply')
        ->and($assistant->content)->toBe($expected)
        ->and(json_decode((string) $assistant->steps, true)[0]['content'])->toBe($expected)
        ->and(json_decode((string) $assistant->document, true)['content'][0]['content'][0]['text'])->toBe($expected);
})->with([
    'whitespace-only reply' => ["\n", 'end_turn', 'This reply came back empty, so nothing was changed. Ask again, or carry on.'],
    'ran out of room' => ['', 'max_tokens', 'This reply ran out of room before it said anything. Ask again, or ask for a shorter answer.'],
    'declined by the model' => ['', 'refusal', 'The model declined to answer this. Try rephrasing your request.'],
    'unrecognised stop reason' => ['', 'something_new', 'This reply came back empty, so nothing was changed. Ask again, or carry on.'],
]);

it('lists the pages a web research reply cited as its sources', function (): void {
    AnthropicSse::fake(AnthropicSse::webResearchReply(
        ['filaforms'],
        'Filaforms builds forms for Filament.',
        'https://www.filaforms.com/?utm_source=claude',
        'Filaforms',
    ));

    settleWebResearchTurn('anthropic', 'claude-sonnet-5', 'c-web-6', '01TURNWEBSOURCESAAAAAAAAAA');
    $user = User::query()->latest('id')->first();

    $reply = collect(resolve(ConversationMessagesQuery::class)->get($user, 'c-web-6'))->firstWhere('role', 'assistant');

    expect($reply['sources'])->toBe([['url' => 'https://www.filaforms.com/', 'title' => 'Filaforms', 'domain' => 'filaforms.com']]);
});

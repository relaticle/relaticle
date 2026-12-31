<?php

declare(strict_types=1);

use App\Actions\Task\CreateTask;
use App\Enums\Plan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Relaticle\Chat\Enums\PendingActionOperation;
use Relaticle\Chat\Enums\PendingActionStatus;
use Relaticle\Chat\Jobs\ProcessChatMessage;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Queries\ConversationMessagesQuery;
use Relaticle\Chat\Services\CreditService;
use Tests\Helpers\AnthropicSse;
use Tests\Helpers\ChatDocument;

function latestAssistantSeedConversation(User $user, string $title = 'T'): string
{
    $conversationId = (string) Str::uuid7();
    DB::table('agent_conversations')->insert([
        'id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => (string) $user->getKey(),
        'workspace_id' => $user->currentWorkspace->getKey(),
        'title' => $title,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $conversationId;
}

/** @param array<string, mixed> $overrides */
function latestAssistantSeedMessage(User $user, string $conversationId, array $overrides = []): string
{
    $id = (string) Str::ulid();
    DB::table('agent_conversation_messages')->insert(array_merge([
        'id' => $id,
        'conversation_id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => (string) $user->getKey(),
        'agent' => 'Relaticle\\Chat\\Agents\\CrmAssistant',
        'role' => 'assistant',
        'content' => '',
        'document' => ChatDocument::emptyJson(),
        'attachments' => '[]',
        'steps' => '[]',
        'usage' => '{}',
        'meta' => '{}',
        'created_at' => now(),
        'updated_at' => now(),
    ], $overrides));

    return $id;
}

/** @return array<string, mixed>|null */
function latestReply(string $conversationId): ?array
{
    return test()->getJson(route('chat.conversations.reply', $conversationId))->assertOk()->json('reply');
}

it('returns the persisted latest assistant message for reconciliation', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $this->actingAs($user);

    $conversationId = latestAssistantSeedConversation($user);
    latestAssistantSeedMessage($user, $conversationId, ['content' => 'Final answer']);

    $result = latestReply($conversationId);

    expect($result['content'])->toBe('Final answer');
});

it('returns the acknowledgement that replaced a blank reply', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $workspace->forceFill(['plan' => Plan::Pro])->save();

    $conversationId = latestAssistantSeedConversation($user);
    $turnId = (string) Str::ulid();

    resolve(CreditService::class)->reserveCredit(
        $workspace,
        reservationKey: "reserve-{$turnId}",
        conversationId: $conversationId,
        userId: (string) $user->getKey(),
    );

    AnthropicSse::fake(AnthropicSse::reply('', 'claude-sonnet-5'));
    Queue::fake();

    (new ProcessChatMessage(
        user: $user,
        workspace: $workspace,
        message: 'Here is part one of my notes.',
        conversationId: $conversationId,
        resolved: ['provider' => 'anthropic', 'model' => 'claude-sonnet-5', 'id' => 'claude-sonnet-5', 'source' => 'explicit'],
        turnId: $turnId,
    ))->handle(resolve(CreditService::class));

    $this->actingAs($user);

    $result = latestReply($conversationId);

    expect($result['content'])->toBe(__('This reply came back empty, so nothing was changed. Ask again, or carry on.'));
});

it('returns still-pending proposal cards so a dropped tool_result can be reconciled (R7)', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $this->actingAs($user);

    $conversationId = latestAssistantSeedConversation($user);
    latestAssistantSeedMessage($user, $conversationId, ['content' => 'Proposed it']);
    $pending = PendingAction::query()->create([
        'workspace_id' => $user->currentWorkspace->getKey(),
        'user_id' => $user->getKey(),
        'conversation_id' => $conversationId,
        'action_class' => CreateTask::class,
        'operation' => PendingActionOperation::Create,
        'entity_type' => 'task',
        'action_data' => ['title' => 'Reconcile me'],
        'display_data' => ['summary' => 'Create task', 'title' => 'Reconcile me'],
        'status' => PendingActionStatus::Pending,
        'expires_at' => now()->addMinutes(15),
    ]);

    $result = latestReply($conversationId);

    expect($result['pending_actions'])->toHaveCount(1)
        ->and($result['pending_actions'][0]['pending_action_id'])->toBe((string) $pending->getKey())
        ->and($result['pending_actions'][0]['status'])->toBe('pending')
        ->and($result['pending_actions'][0]['operation'])->toBe('create');
});

it('does not return resolved or expired cards for reconciliation', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $this->actingAs($user);

    $conversationId = (string) Str::uuid7();
    DB::table('agent_conversations')->insert([
        'id' => $conversationId, 'participant_type' => 'user', 'participant_id' => (string) $user->getKey(),
        'workspace_id' => $user->currentWorkspace->getKey(), 'title' => 'T',
        'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('agent_conversation_messages')->insert([
        'id' => (string) Str::ulid(), 'conversation_id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => (string) $user->getKey(), 'agent' => 'Relaticle\\Chat\\Agents\\CrmAssistant',
        'role' => 'assistant', 'content' => 'x', 'document' => ChatDocument::emptyJson(),
        'attachments' => '[]', 'steps' => '[]', 'usage' => '{}', 'meta' => '{}',
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $base = [
        'workspace_id' => $user->currentWorkspace->getKey(), 'user_id' => $user->getKey(),
        'conversation_id' => $conversationId, 'action_class' => CreateTask::class,
        'operation' => PendingActionOperation::Create, 'entity_type' => 'task',
        'action_data' => ['title' => 'x'], 'display_data' => ['title' => 'x'],
    ];
    PendingAction::query()->create([...$base, 'status' => PendingActionStatus::Approved, 'expires_at' => now()->addMinutes(15), 'resolved_at' => now()]);
    PendingAction::query()->create([...$base, 'status' => PendingActionStatus::Pending, 'expires_at' => now()->subMinute()]);

    $result = latestReply($conversationId);

    expect($result['pending_actions'])->toBeEmpty();
});

it('returns the most recent assistant message when several exist', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $this->actingAs($user);

    $conversationId = latestAssistantSeedConversation($user);

    $base = [
        'conversation_id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => (string) $user->getKey(),
        'agent' => 'Relaticle\\Chat\\Agents\\CrmAssistant',
        'document' => ChatDocument::emptyJson(),
        'attachments' => '[]',
        'steps' => '[]',
        'usage' => '{}',
        'meta' => '{}',
    ];

    DB::table('agent_conversation_messages')->insert([
        ...$base,
        'id' => (string) Str::ulid(),
        'role' => 'assistant',
        'content' => 'Earlier answer',
        'created_at' => now()->subMinute(),
        'updated_at' => now()->subMinute(),
    ]);
    $latestId = (string) Str::ulid();
    DB::table('agent_conversation_messages')->insert([
        ...$base,
        'id' => $latestId,
        'role' => 'assistant',
        'content' => 'Latest answer',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $result = latestReply($conversationId);

    expect($result)->toMatchArray(['id' => $latestId, 'content' => 'Latest answer']);
});

it('returns null when the conversation has no assistant message', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $this->actingAs($user);

    $conversationId = latestAssistantSeedConversation($user);
    DB::table('agent_conversation_messages')->insert([
        'id' => (string) Str::ulid(),
        'conversation_id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => (string) $user->getKey(),
        'agent' => 'Relaticle\\Chat\\Agents\\CrmAssistant',
        'role' => 'user',
        'content' => 'A question',
        'document' => ChatDocument::emptyJson(),
        'attachments' => '[]',
        'steps' => '[]',
        'usage' => '{}',
        'meta' => '{}',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(latestReply($conversationId))->toBeNull();
});

it('does not leak another tenant assistant message (cross-tenant scoping)', function (): void {
    $owner = User::factory()->withPersonalWorkspace()->create();
    $attacker = User::factory()->withPersonalWorkspace()->create();

    $conversationId = (string) Str::uuid7();
    DB::table('agent_conversations')->insert([
        'id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => (string) $owner->getKey(),
        'workspace_id' => $owner->currentWorkspace->getKey(),
        'title' => 'Secret',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('agent_conversation_messages')->insert([
        'id' => (string) Str::ulid(),
        'conversation_id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => (string) $owner->getKey(),
        'agent' => 'Relaticle\\Chat\\Agents\\CrmAssistant',
        'role' => 'assistant',
        'content' => 'Confidential answer',
        'document' => ChatDocument::emptyJson(),
        'attachments' => '[]',
        'steps' => '[]',
        'usage' => '{}',
        'meta' => '{}',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($attacker);
    expect(latestReply($conversationId))->toBeNull();
});

it('returns the display blocks of the latest reply', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $this->actingAs($user);

    $conversationId = latestAssistantSeedConversation($user);
    DB::table('agent_conversation_messages')->insert([
        'id' => (string) Str::ulid(),
        'conversation_id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => (string) $user->getKey(),
        'agent' => 'Relaticle\\Chat\\Agents\\CrmAssistant',
        'role' => 'assistant',
        'content' => 'Here are your companies and contacts.',
        'document' => ChatDocument::emptyJson(),
        'attachments' => '[]',
        'steps' => storedToolSteps([
            ['id' => 'toolu_1', 'name' => 'ListCompaniesTool', 'arguments' => [], 'result' => json_encode([
                'data' => [],
                'display_block' => ['block' => 'records_table', 'title' => 'Companies'],
            ])],
            ['id' => 'toolu_2', 'name' => 'ListPeopleTool', 'arguments' => [], 'result' => json_encode([
                'data' => [],
                'display_block' => ['block' => 'records_table', 'title' => 'People'],
            ])],
        ]),
        'usage' => '{}',
        'meta' => '{}',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $result = latestReply($conversationId);

    expect($result['content'])->toBe('Here are your companies and contacts.')
        ->and(array_column($result['display_blocks'], 'title'))->toBe(['Companies', 'People']);
});

it('lists the tools a turn ran, leaving out proposals and calls that failed', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $this->actingAs($user);

    $conversationId = latestAssistantSeedConversation($user);
    latestAssistantSeedMessage($user, $conversationId, [
        'content' => 'Two of them need a follow-up.',
        'steps' => storedToolSteps([
            ['id' => 'toolu_1', 'name' => 'ListCompaniesTool', 'result' => json_encode(['data' => [], 'total' => 6])],
            ['id' => 'toolu_2', 'name' => 'GetCompanyTool', 'result' => json_encode(['data' => ['id' => 'a'], 'total' => 1])],
            ['id' => 'toolu_3', 'name' => 'GetCompanyTool', 'result' => json_encode(['data' => ['id' => 'b'], 'total' => 1])],
            ['id' => 'toolu_4', 'name' => 'ListPeopleTool', 'result' => json_encode(['error' => 'Unknown filter'])],
            ['id' => 'toolu_5', 'name' => 'CreateTaskTool', 'result' => json_encode(['type' => 'pending_action', 'pending_action_id' => (string) Str::ulid()])],
            ['id' => 'toolu_6', 'name' => 'SearchDocsTool', 'result' => 'Plain text answer'],
        ]),
    ]);

    $expected = [
        ['name' => 'ListCompaniesTool', 'count' => 6],
        ['name' => 'GetCompanyTool', 'count' => null],
        ['name' => 'SearchDocsTool', 'count' => null],
    ];

    expect(latestReply($conversationId)['tools'])->toBe($expected)
        ->and(resolve(ConversationMessagesQuery::class)->get($user, $conversationId)[0]['tools'])->toBe($expected);
});

it('does not leak another tenant tables', function (): void {
    $owner = User::factory()->withPersonalWorkspace()->create();
    $attacker = User::factory()->withPersonalWorkspace()->create();

    $conversationId = (string) Str::uuid7();
    DB::table('agent_conversations')->insert([
        'id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => (string) $owner->getKey(),
        'workspace_id' => $owner->currentWorkspace->getKey(),
        'title' => 'Secret',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('agent_conversation_messages')->insert([
        'id' => (string) Str::ulid(),
        'conversation_id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => (string) $owner->getKey(),
        'agent' => 'Relaticle\\Chat\\Agents\\CrmAssistant',
        'role' => 'assistant',
        'content' => 'Confidential answer',
        'document' => ChatDocument::emptyJson(),
        'attachments' => '[]',
        'steps' => '[]',
        'usage' => '{}',
        'meta' => '{}',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($attacker);

    expect(latestReply($conversationId))->toBeNull();
});

it('exposes the conversation title for header sync', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $this->actingAs($user);

    $conversationId = latestAssistantSeedConversation($user, 'Create 3 random companies');

    $this->getJson(route('chat.conversations.title', $conversationId))->assertExactJson(['title' => 'Create 3 random companies']);
});

it('does not leak another tenant conversation title via a client-supplied id', function (): void {
    $owner = User::factory()->withPersonalWorkspace()->create();
    $attacker = User::factory()->withPersonalWorkspace()->create();

    $conversationId = (string) Str::uuid7();
    DB::table('agent_conversations')->insert([
        'id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => (string) $owner->getKey(),
        'workspace_id' => $owner->currentWorkspace->getKey(),
        'title' => 'Secret title',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($attacker);

    $this->getJson(route('chat.conversations.title', $conversationId))->assertExactJson(['title' => null]);
});

<?php

declare(strict_types=1);

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Relaticle\Chat\Models\AgentConversation;
use Relaticle\Chat\Queries\ConversationMessagesQuery;
use Relaticle\Chat\Queries\ConversationsQuery;
use Tests\Helpers\ChatDocument;

it('lists only conversations scoped to the current workspace', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $otherWorkspace = Workspace::factory()->create(['user_id' => $user->getKey()]);
    $user->workspaces()->attach($otherWorkspace, ['role' => 'admin']);

    DB::table('agent_conversations')->insert([
        [
            'id' => 'conv-current',
            'participant_type' => 'user',
            'participant_id' => $user->getKey(),
            'workspace_id' => $user->current_workspace_id,
            'title' => 'Current workspace',
            'created_at' => now(),
            'updated_at' => now(),
        ],
        [
            'id' => 'conv-other',
            'participant_type' => 'user',
            'participant_id' => $user->getKey(),
            'workspace_id' => $otherWorkspace->getKey(),
            'title' => 'Other workspace',
            'created_at' => now(),
            'updated_at' => now(),
        ],
    ]);

    $rows = new ConversationsQuery()->recent($user);

    expect($rows)->toHaveCount(1)
        ->and($rows->first()->id)->toBe('conv-current');
});

it('answers for the workspace the page shows, and only to its members', function (): void {
    [$user, $stranger] = User::factory()->count(2)->withPersonalWorkspace()->create();
    $shown = $user->current_workspace_id;
    $user->switchWorkspace(Workspace::factory()->create(['user_id' => $user->getKey()]));
    $start = fn (User $member): TestResponse => $this->actingAs($member)->postJson(route('chat.conversations.create'), ['document' => ChatDocument::fromText('Hello')], ['X-Workspace' => $shown]);

    $chat = $start($user)->assertOk()->json('conversation_id');
    $start($stranger)->assertNotFound();

    expect(AgentConversation::query()->sole())->id->toBe($chat)->workspace_id->toBe($shown);
});

it('counts the messages of the workspace the page shows, not of the one opened since', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $shown = $user->currentWorkspace;
    $opened = Workspace::factory()->create(['user_id' => $user->getKey()]);
    $user->switchWorkspace($opened);
    RateLimiter::increment(md5('chat-send'.$shown->getKey()), amount: 1000);

    $this->actingAs($user)->postJson(route('chat.send'), ['document' => ChatDocument::fromText('Hello')], ['X-Workspace' => $shown->getKey()])->assertTooManyRequests();
});

it('returns null from ConversationsQuery::find for cross-workspace conversation ids', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $otherWorkspace = Workspace::factory()->create(['user_id' => $user->getKey()]);
    $user->workspaces()->attach($otherWorkspace, ['role' => 'admin']);

    DB::table('agent_conversations')->insert([
        'id' => 'conv-foreign',
        'participant_type' => 'user',
        'participant_id' => $user->getKey(),
        'workspace_id' => $otherWorkspace->getKey(),
        'title' => 'Foreign',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(new ConversationsQuery()->find($user, 'conv-foreign'))->toBeNull();
});

it('lists no messages from a conversation in another workspace of the same user', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $otherWorkspace = Workspace::factory()->create(['user_id' => $user->getKey()]);
    $user->workspaces()->attach($otherWorkspace, ['role' => 'admin']);

    DB::table('agent_conversations')->insert([
        'id' => 'conv-foreign-messages',
        'participant_type' => $user->getMorphClass(),
        'participant_id' => $user->getKey(),
        'workspace_id' => $otherWorkspace->getKey(),
        'title' => 'Foreign',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('agent_conversation_messages')->insert([
        'id' => '019df800-3333-7000-8000-000000000001',
        'conversation_id' => 'conv-foreign-messages',
        'participant_type' => $user->getMorphClass(),
        'participant_id' => (string) $user->getKey(),
        'agent' => 'crm',
        'role' => 'user',
        'content' => 'Written in the other workspace',
        'document' => ChatDocument::emptyJson(),
        'attachments' => '[]',
        'steps' => '[]',
        'usage' => '{}',
        'meta' => '{}',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(resolve(ConversationMessagesQuery::class)->get($user, 'conv-foreign-messages'))->toBe([]);
});

it('scopes a conversation listing to the participant type, not just the id', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();

    DB::table('agent_conversations')->insert([
        [
            'id' => 'conv-mine',
            'participant_type' => $user->getMorphClass(),
            'participant_id' => $user->getKey(),
            'workspace_id' => $user->current_workspace_id,
            'title' => 'Mine',
            'created_at' => now(),
            'updated_at' => now(),
        ],
        [
            'id' => 'conv-other-morph',
            'participant_type' => 'workspace',
            'participant_id' => $user->getKey(),
            'workspace_id' => $user->current_workspace_id,
            'title' => 'Not a user conversation',
            'created_at' => now(),
            'updated_at' => now(),
        ],
    ]);

    expect(new ConversationsQuery()->recent($user)->pluck('id')->all())->toBe(['conv-mine']);
});

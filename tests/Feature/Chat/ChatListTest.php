<?php

declare(strict_types=1);

use App\Models\User;
use App\Web\Chats\Controllers\ChatListController;
use App\Web\Chats\Presenters\SidebarChats;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Relaticle\Chat\Queries\ConversationsQuery;
use Tests\Helpers\ChatDocument;

mutates(ChatListController::class, SidebarChats::class, ConversationsQuery::class);

beforeEach(function (): void {
    $this->user = User::factory()->withPersonalWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);
    $this->allChats = route('app.frame.chats', $this->workspace);
    $this->page = route('app.chats', $this->workspace);
});

function chatListSeed(User $user, int $count, string $prefix = 'Chat'): void
{
    DB::table('agent_conversations')->insert(array_map(fn (int $i): array => [
        'id' => "{$prefix}-{$i}",
        'participant_type' => 'user',
        'participant_id' => $user->getKey(),
        'workspace_id' => $user->current_workspace_id,
        'title' => "{$prefix} {$i}",
        'created_at' => now()->subMinutes($i),
        'updated_at' => now()->subMinutes($i),
    ], $count === 0 ? [] : range(1, $count)));
}

it('lists up to 50 chats newest first when the search is empty or blank', function (string $search): void {
    chatListSeed($this->user, 60);

    $titles = $this->getJson("{$this->allChats}?q=".urlencode($search))->assertOk()->collect('chats')->pluck('title');

    expect($titles)->toHaveCount(50)
        ->and($titles->first())->toBe('Chat 1')
        ->and($titles->last())->toBe('Chat 50');
})->with(['empty' => '', 'whitespace' => '   ']);

it('finds chats by title and by message content, and nothing for a search that matches nothing', function (): void {
    DB::table('agent_conversations')->insert([
        ['id' => 's1', 'participant_type' => 'user', 'participant_id' => $this->user->getKey(), 'workspace_id' => $this->user->current_workspace_id, 'title' => 'About Acme Corp', 'created_at' => now()->subMinutes(1), 'updated_at' => now()->subMinutes(1)],
        ['id' => 's2', 'participant_type' => 'user', 'participant_id' => $this->user->getKey(), 'workspace_id' => $this->user->current_workspace_id, 'title' => 'Generic title', 'created_at' => now()->subMinutes(2), 'updated_at' => now()->subMinutes(2)],
        ['id' => 's3', 'participant_type' => 'user', 'participant_id' => $this->user->getKey(), 'workspace_id' => $this->user->current_workspace_id, 'title' => 'Pipeline review', 'created_at' => now()->subMinutes(3), 'updated_at' => now()->subMinutes(3)],
    ]);
    DB::table('agent_conversation_messages')->insert([
        'id' => 'msg1',
        'conversation_id' => 's2',
        'participant_type' => 'user',
        'participant_id' => $this->user->getKey(),
        'agent' => 'Relaticle\\Chat\\Agents\\CrmAssistant',
        'role' => 'user',
        'content' => 'Find me companies in Berlin please',
        'document' => ChatDocument::emptyJson(),
        'attachments' => '[]',
        'steps' => '[]',
        'usage' => '{}',
        'meta' => '{}',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $ids = fn (string $search): array => $this->getJson("{$this->allChats}?q=".urlencode($search))->assertOk()->collect('chats')->pluck('id')->all();

    expect($ids('Acme'))->toBe(['s1'])
        ->and($ids('Berlin'))->toBe(['s2'])
        ->and($ids('doesnotmatchanything'))->toBe([]);
});

it('keeps the chats of another member out of the list and the search', function (): void {
    $stranger = User::factory()->withPersonalWorkspace()->create();
    chatListSeed($stranger, 2, 'Secret');
    chatListSeed($this->user, 1);

    expect($this->getJson($this->allChats)->collect('chats')->pluck('title')->all())->toBe(['Chat 1'])
        ->and($this->getJson("{$this->allChats}?q=Secret")->json('chats'))->toBe([]);
});

it('gives each sidebar chat its full title and the addresses that open, rename and delete it', function (): void {
    DB::table('agent_conversations')->insert([
        'id' => 'c-menu',
        'participant_type' => 'user',
        'participant_id' => $this->user->getKey(),
        'workspace_id' => $this->user->current_workspace_id,
        'title' => 'Quarterly pipeline review with the Acme buying committee',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('chats.items.0.id', 'c-menu')
        ->where('chats.items.0.title', 'Quarterly pipeline review with the Acme buying committee')
        ->where('chats.items.0.url', route('app.chats', ['workspace' => $this->workspace, 'conversationId' => 'c-menu']))
        ->where('chats.items.0.renameUrl', route('chat.rename', ['conversationId' => 'c-menu']))
        ->where('chats.items.0.deleteUrl', route('chat.conversations.destroy', ['conversation' => 'c-menu'])));
});

it('offers all chats from the sidebar only past seven chats', function (int $count, int $shown, bool $hasMore): void {
    chatListSeed($this->user, $count);

    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->has('chats.items', $shown)
        ->where('chats.hasMore', $hasMore));
})->with([
    'no chats' => [0, 0, false],
    'seven chats' => [7, 7, false],
    'eight chats' => [8, 7, true],
]);

it('deletes only the chat asked for and never a chat of another member', function (): void {
    chatListSeed($this->user, 2);
    $stranger = User::factory()->withPersonalWorkspace()->create();
    chatListSeed($stranger, 1, 'Theirs');

    $this->deleteJson(route('chat.conversations.destroy', 'Chat-2'))->assertSuccessful();
    $this->deleteJson(route('chat.conversations.destroy', 'Theirs-1'))->assertNotFound();

    expect(DB::table('agent_conversations')->orderBy('id')->pluck('id')->all())->toBe(['Chat-1', 'Theirs-1']);
});

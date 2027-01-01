<?php

declare(strict_types=1);

namespace Tests\Helpers;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pest\Browser\Api\AwaitableWebpage;

final class ChatBrowser
{
    /**
     * Insert an agent_conversations row directly: the browser suites seed
     * conversations at the SQL layer so a page mounts with history already
     * present. Pass $id when the test builds URLs before seeding.
     */
    public static function seedConversation(User $user, int|string $workspaceId, string $title, ?string $id = null): string
    {
        $id ??= (string) Str::uuid7();

        DB::table('agent_conversations')->insert([
            'id' => $id,
            'participant_type' => 'user',
            'participant_id' => (string) $user->getKey(),
            'workspace_id' => $workspaceId,
            'title' => $title,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    /**
     * Ids are sortable strings, not uuid7, so ORDER BY id in ConversationMessagesQuery
     * does not rest on uuid7 staying monotonic under a tight insert loop.
     */
    public static function seedSequencedMessages(string $conversationId, User $user, int $count, CarbonImmutable $baseline, string $prefix = 'seq'): void
    {
        $rows = [];

        foreach (range(1, $count) as $i) {
            $rows[] = [
                'id' => sprintf('%s-%04d', $prefix, $i),
                'conversation_id' => $conversationId,
                'participant_type' => 'user',
                'participant_id' => (string) $user->getKey(),
                'agent' => 'Relaticle\\Chat\\Agents\\CrmAssistant',
                'role' => 'user',
                'content' => sprintf('Seeded message %04d', $i),
                'document' => ChatDocument::emptyJson(),
                'attachments' => '[]',
                'steps' => '[]',
                'usage' => '{}',
                'meta' => '{}',
                'created_at' => $baseline->copy()->addMinutes($i),
                'updated_at' => $baseline->copy()->addMinutes($i),
            ];
        }

        DB::table('agent_conversation_messages')->insert($rows);
    }

    /**
     * Without a conversation this opens the side panel on Home with a new chat in it.
     */
    public static function logIn(User $user, string $slug, ?string $conversationId = null): AwaitableWebpage
    {
        if ($conversationId !== null) {
            return visitAs($user, "/app/{$slug}/chats/{$conversationId}")
                ->assertPresent('[data-chat-context="conversation"]');
        }

        $page = visitAs($user, "/app/{$slug}")->assertPresent('[data-chat-context="dashboard"] [contenteditable="true"]');
        $page->script("window.dispatchEvent(new CustomEvent('chat:open-panel'))");

        return $page->assertPresent('[data-chat-context="side-panel"] [contenteditable="true"]');
    }

    /**
     * JS that resolves the script behind the chat on the current page, for a state
     * that no event or answer of the server can bring about. React holds it in the
     * context around the chat. A chat that shows wins over one that is mounted but hidden.
     */
    public static function resolveInterface(string $variable = 'data'): string
    {
        return <<<JS
            const hosts = Array.from(document.querySelectorAll('[data-chat-context="conversation"], [data-chat-context="side-panel"]'));
            const host = hosts.find((el) => el.offsetParent !== null) ?? hosts[0];

            if (! host) {
                throw new Error('No chat is mounted on this page.');
            }

            let drawn = host[Object.keys(host).find((key) => key.startsWith('__reactFiber$'))];

            while (drawn && typeof drawn.memoizedProps?.value?.sendMessage !== 'function') {
                drawn = drawn.return;
            }

            if (! drawn) {
                throw new Error('The chat on this page has no script.');
            }

            const {$variable} = drawn.memoizedProps.value;
        JS;
    }
}

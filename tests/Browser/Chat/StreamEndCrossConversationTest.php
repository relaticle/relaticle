<?php

declare(strict_types=1);

use App\Models\User;
use App\Web\Chats\Controllers\ChatPageController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Helpers\ChatBrowser;

mutates(ChatPageController::class);

it('does not write a queued document from conversation A into conversation B\'s live composer', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $conversationA = (string) Str::uuid7();
    $conversationB = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'conv a', $conversationA);
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'conv b', $conversationB);

    $editor = '[data-chat-context="conversation"] [contenteditable="true"]';
    $resolveInterface = ChatBrowser::resolveInterface();

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationA)
        ->assertSourceHas('placeholder="Ask anything..."');

    $page->script(<<<JS
        (() => {
            {$resolveInterface}
            window.Echo = null;
            data.reconcileLatestAssistant = () => new Promise((resolve) => {
                window.__release509 = () => resolve(null);
            });
            data.queuedSend = {
                document: {
                    type: 'doc',
                    content: [{ type: 'paragraph', content: [{ type: 'text', text: 'MARKER_FROM_CONVERSATION_A' }] }],
                },
                model: null,
            };
            data.handleStreamEnd({ invocation_id: null });
            return true;
        })();
    JS);

    $page->click("nav[aria-label=\"Sidebar navigation\"] a[href*=\"{$conversationB}\"]")
        ->assertPathIs("/app/{$workspace->slug}/chats/{$conversationB}");

    $page->click($editor)->type($editor, 'B_OWN_TYPED_CONTENT');

    $page->script(<<<'JS'
        (() => { window.__release509(); return true; })();
    JS);

    $bComposerText = null;
    for ($i = 0; $i < 30; $i++) {
        $bComposerText = $page->script(<<<'JS'
            (() => {
                const el = document.querySelector('[data-chat-context="conversation"] [contenteditable="true"]');
                return el ? el.textContent : null;
            })();
        JS);
        if ($bComposerText === 'B_OWN_TYPED_CONTENT') {
            break;
        }
        usleep(100_000);
    }

    expect($bComposerText)->toBe('B_OWN_TYPED_CONTENT');

    $conversationARowCount = DB::table('agent_conversation_messages')
        ->where('conversation_id', $conversationA)
        ->count();
    expect($conversationARowCount)->toBe(0);

    $conversationBRowCount = DB::table('agent_conversation_messages')
        ->where('conversation_id', $conversationB)
        ->count();
    expect($conversationBRowCount)->toBe(0);
});

it('still sends a queued message when the instance was not torn down', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $conversationId = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'conv single', $conversationId);

    $resolveInterface = ChatBrowser::resolveInterface();

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationId)
        ->assertSourceHas('placeholder="Ask anything..."');

    $page->script(<<<JS
        (() => {
            {$resolveInterface}
            window.Echo = null;
            data.reconcileLatestAssistant = () => new Promise((resolve) => {
                window.__release509happy = () => resolve(null);
            });
            data.queuedSend = {
                document: {
                    type: 'doc',
                    content: [{ type: 'paragraph', content: [{ type: 'text', text: 'QUEUED_HAPPY_PATH' }] }],
                },
                text: 'QUEUED_HAPPY_PATH',
                model: null,
            };
            data.handleStreamEnd({ invocation_id: null });
            return true;
        })();
    JS);

    $page->script(<<<'JS'
        (() => { window.__release509happy(); return true; })();
    JS);

    $userMessageCount = null;
    for ($i = 0; $i < 30; $i++) {
        $userMessageCount = $page->script(<<<JS
            (() => {
                {$resolveInterface}
                return data.messages.filter((m) => m.role === 'user' && m.content === 'QUEUED_HAPPY_PATH').length;
            })();
        JS);
        if ($userMessageCount === 1) {
            break;
        }
        usleep(100_000);
    }

    expect($userMessageCount)->toBe(1);
});

it('sends the file along that was there when the waiting message was sent', function (string $text): void {
    $user = User::factory()->withWorkspace()->create();
    $conversationId = ChatBrowser::seedConversation($user, $user->currentWorkspace->getKey(), 'conv file');
    $resolveInterface = ChatBrowser::resolveInterface();
    $page = ChatBrowser::logIn($user, $user->currentWorkspace->slug, $conversationId)->assertSourceHas('placeholder="Ask anything..."');

    $page->script(<<<JS
        (() => {
            {$resolveInterface}
            window.Echo = null;
            window.chat = data;
            data.isStreaming = true;
            data.pendingAttachment = { id: 'file', name: 'leads.csv', kind: 'csv', row_count: 3 };
            data.localEditor().setText('{$text}');
            data.sendMessage();
            data.localEditor().setText('typed since');
            data.isStreaming = false;
            data.flushQueuedSend();
        })();
    JS);

    $page->assertScript('window.chat.messages.filter((message) => message.role === "user").map((message) => [message.content, message.attachment?.name])', [[$text, 'leads.csv']])
        ->assertScript('window.chat.pendingAttachment', null)
        ->assertScript('window.chat.localEditor().getText()', 'typed since');
})->with(['with words' => 'Import these', 'on its own' => '']);

it('gives waiting messages back that are too long to go out as one', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $conversationId = ChatBrowser::seedConversation($user, $user->currentWorkspace->getKey(), 'conv long');
    $resolveInterface = ChatBrowser::resolveInterface();
    $page = ChatBrowser::logIn($user, $user->currentWorkspace->slug, $conversationId)->assertSourceHas('placeholder="Ask anything..."');

    $page->script(<<<JS
        (() => {
            {$resolveInterface}
            window.chat = data;
            data.isStreaming = true;
            for (const letter of ['a', 'b']) {
                data.localEditor().setText(letter.repeat(3000));
                data.sendMessage();
            }
            data.isStreaming = false;
            data.flushQueuedSend();
        })();
    JS);

    $page->assertScript('window.chat.localEditor().getDocument().content.map((part) => part.content[0].text.length)', [3000, 3000])
        ->assertScript('window.chat.messages.length', 0);
});

it('does not touch the editor or send when destroy lands between flushQueuedSend scheduling its tick and the tick firing', function (): void {
    Queue::fake();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $conversationId = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'conv flush race', $conversationId);

    $editor = '[data-chat-context="conversation"] [contenteditable="true"]';
    $resolveInterface = ChatBrowser::resolveInterface();
    $conversationIdJson = json_encode($conversationId);

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationId)
        ->assertSourceHas('placeholder="Ask anything..."');

    $page->click($editor)->type($editor, 'OWN_TYPED_CONTENT');

    $page->script(<<<JS
        (() => {
            {$resolveInterface}
            window.Echo = null;
            data.conversationId = {$conversationIdJson};
            data.queuedSend = {
                document: {
                    type: 'doc',
                    content: [{ type: 'paragraph', content: [{ type: 'text', text: 'MARKER_QUEUED_SEND' }] }],
                },
                model: null,
            };
            data.flushQueuedSend();
            data.destroyed = true;
            return true;
        })();
    JS);

    $page->wait(2);

    $editorTextAfterRace = $page->script(<<<'JS'
        (() => {
            const el = document.querySelector('[data-chat-context="conversation"] [contenteditable="true"]');
            return el ? el.textContent : null;
        })();
    JS);

    expect($editorTextAfterRace)->toBe('OWN_TYPED_CONTENT');

    $sentMarkerCount = $page->script(<<<JS
        (() => {
            {$resolveInterface}
            return data.messages.filter((m) => m.content === 'MARKER_QUEUED_SEND').length;
        })();
    JS);

    expect($sentMarkerCount)->toBe(0);

    expect(DB::table('agent_conversation_messages')
        ->where('conversation_id', $conversationId)
        ->count())->toBe(0);
});

it('does not paint a stream still arriving for conversation A into the transcript of conversation B', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $conversationA = (string) Str::uuid7();
    $conversationB = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'conv a', $conversationA);
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'conv b', $conversationB);

    $resolveInterface = ChatBrowser::resolveInterface();

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationA)
        ->assertSourceHas('placeholder="Ask anything..."');

    $leaked = $page->script(<<<JS
        (() => {
            {$resolveInterface}

            data.messages = [];
            data.conversationId = '{$conversationB}';
            data.channelConversationId = '{$conversationA}';

            data.handleStreamStart({ invocation_id: 'inv-a' });
            data.handleTextDelta({ invocation_id: 'inv-a', delta: 'LEAKED_FROM_CONVERSATION_A' });
            data.handleToolCall({ invocation_id: 'inv-a', tool_name: 'list-companies-tool' });

            return {
                transcript: data.messages.map((m) => m.content ?? '').join(' '),
                streaming: data.isStreaming,
                toolStatus: data.currentToolStatus,
            };
        })();
    JS);

    expect($leaked['transcript'])->not->toContain('LEAKED_FROM_CONVERSATION_A')
        ->and($leaked['transcript'])->toBe('')
        ->and($leaked['streaming'])->toBeFalse()
        ->and($leaked['toolStatus'])->toBeNull();
});

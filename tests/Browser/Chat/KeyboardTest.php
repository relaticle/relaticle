<?php

declare(strict_types=1);

use App\Models\User;
use App\Web\Chats\Controllers\ChatPageController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Relaticle\Chat\Agents\CrmAssistant;
use Tests\Helpers\ChatBrowser;
use Tests\Helpers\ChatDocument;

mutates(ChatPageController::class);

const KEYBOARD_TEST_EDITOR = '[data-chat-context="conversation"] [contenteditable="true"]';
const KEYBOARD_TEST_SWITCHER = '[role="dialog"][aria-label="Switch conversation"]';
const KEYBOARD_TEST_MESSAGE_SEARCH = '[role="dialog"][aria-label="Search this conversation"]';

function keyboardTestSeedFiller(string $conversationId, User $user, string $prefix, int $total, string $needle): void
{
    $rows = [];

    foreach (range(1, $total) as $i) {
        $rows[] = [
            'id' => sprintf('%s-%04d', $prefix, $i),
            'conversation_id' => $conversationId,
            'participant_type' => 'user',
            'participant_id' => $user->getKey(),
            'agent' => CrmAssistant::class,
            'role' => $i % 2 === 1 ? 'user' : 'assistant',
            'content' => $i === 2 ? $needle : "filler line {$i}",
            'document' => ChatDocument::emptyJson(),
            'attachments' => '[]',
            'steps' => '[]',
            'usage' => '{}',
            'meta' => '{}',
            'created_at' => now()->subMinutes($total - $i + 1),
            'updated_at' => now()->subMinutes($total - $i + 1),
        ];
    }

    DB::table('agent_conversation_messages')->insert($rows);
}

function keyboardTestInsertMessage(string $conversationId, User $user, string $role, string $content): void
{
    DB::table('agent_conversation_messages')->insert([
        'id' => (string) Str::uuid7(),
        'conversation_id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => $user->getKey(),
        'agent' => CrmAssistant::class,
        'role' => $role,
        'content' => $content,
        'document' => ChatDocument::emptyJson(),
        'attachments' => '[]',
        'steps' => '[]',
        'usage' => '{}',
        'meta' => '{}',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

it('opens the switcher on Cmd/Ctrl+O, filters as you type, and Enter navigates to the highlighted chat', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $conversationA = (string) Str::uuid7();
    $conversationB = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'Alpha planning thread', $conversationA);
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'Bravo onboarding notes', $conversationB);
    keyboardTestInsertMessage($conversationA, $user, 'user', 'Alpha seed message');
    keyboardTestInsertMessage($conversationB, $user, 'user', 'Bravo seed message');

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationA)
        ->assertSourceHas('Alpha seed message');

    $page->click(KEYBOARD_TEST_EDITOR)->keys(KEYBOARD_TEST_EDITOR, 'Control+o');
    $page->assertVisible(KEYBOARD_TEST_SWITCHER);
    $page->assertSeeIn(KEYBOARD_TEST_SWITCHER, 'Alpha planning thread');
    $page->assertSeeIn(KEYBOARD_TEST_SWITCHER, 'Bravo onboarding notes');

    $page->type(KEYBOARD_TEST_SWITCHER.' input[type="search"]', 'Bravo');
    $page->assertSeeIn(KEYBOARD_TEST_SWITCHER, 'Bravo onboarding notes');
    $page->assertDontSeeIn(KEYBOARD_TEST_SWITCHER, 'Alpha planning thread');

    $page->keys(KEYBOARD_TEST_SWITCHER.' input[type="search"]', 'Enter');

    $page->assertPathIs("/app/{$workspace->slug}/chats/{$conversationB}")
        ->assertSourceHas('Bravo seed message');
    $page->assertMissing(KEYBOARD_TEST_SWITCHER);
});

it('opens the switcher and search from a key pressed outside the chat', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $conversationA = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'Alpha planning thread', $conversationA);
    keyboardTestInsertMessage($conversationA, $user, 'user', 'Alpha seed message');

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationA)
        ->assertSourceHas('Alpha seed message');

    $focusOutsideChat = 'document.activeElement?.blur(); document.querySelector(\'[data-chat-context="conversation"]\').contains(document.activeElement)';

    expect($page->script($focusOutsideChat))->toBeFalse();
    $page->keys('nav[aria-label=Topbar] h1', 'Control+o');
    $page->assertVisible(KEYBOARD_TEST_SWITCHER);
    $page->keys(KEYBOARD_TEST_SWITCHER.' input[type="search"]', 'Escape');
    $page->assertMissing(KEYBOARD_TEST_SWITCHER);

    expect($page->script($focusOutsideChat))->toBeFalse();
    $page->keys('nav[aria-label=Topbar] h1', 'Control+f');
    $page->assertVisible(KEYBOARD_TEST_MESSAGE_SEARCH);
});

it('closes the switcher on Esc without navigating', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $conversationA = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'Alpha planning thread', $conversationA);
    keyboardTestInsertMessage($conversationA, $user, 'user', 'Alpha seed message');

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationA)
        ->assertSourceHas('Alpha seed message');

    $page->click(KEYBOARD_TEST_EDITOR)->keys(KEYBOARD_TEST_EDITOR, 'Control+o');
    $page->assertVisible(KEYBOARD_TEST_SWITCHER);

    $page->keys(KEYBOARD_TEST_SWITCHER.' input[type="search"]', 'Escape');

    $page->assertMissing(KEYBOARD_TEST_SWITCHER);
    $page->assertPathIs("/app/{$workspace->slug}/chats/{$conversationA}");
});

it('enters edit mode on the last user message when ArrowUp is pressed in an empty composer', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $conversationId = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'Arrow up chat', $conversationId);
    keyboardTestInsertMessage($conversationId, $user, 'user', 'my original message');
    keyboardTestInsertMessage($conversationId, $user, 'assistant', 'an assistant reply');

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationId)
        ->assertSourceHas('my original message');

    $page->click(KEYBOARD_TEST_EDITOR)->keys(KEYBOARD_TEST_EDITOR, 'ArrowUp');

    $page->assertVisible('textarea[aria-label="Edit message"]');
    $page->assertValue('textarea[aria-label="Edit message"]', 'my original message');
});

it('does not enter edit mode when the composer has unsent text', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $conversationId = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'Arrow up guarded chat', $conversationId);
    keyboardTestInsertMessage($conversationId, $user, 'user', 'my original message');

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationId)
        ->assertSourceHas('my original message');

    $page->click(KEYBOARD_TEST_EDITOR)->type(KEYBOARD_TEST_EDITOR, 'a draft in progress');
    $page->keys(KEYBOARD_TEST_EDITOR, 'ArrowUp');

    $page->assertMissing('textarea[aria-label="Edit message"]');
});

it('opens search on Cmd/Ctrl+F and pages back through history to reach a hit below the first page', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $conversationId = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'Deep history chat', $conversationId);

    keyboardTestSeedFiller($conversationId, $user, 'ks', 110, 'the Northwind renewal');

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationId)
        ->assertSourceHas('filler line 110');

    $page->assertMissing('[data-message-id="ks-0002"]');

    $page->click(KEYBOARD_TEST_EDITOR)->keys(KEYBOARD_TEST_EDITOR, 'Control+f');
    $page->assertVisible(KEYBOARD_TEST_MESSAGE_SEARCH);

    $page->type(KEYBOARD_TEST_MESSAGE_SEARCH.' input[type="search"]', 'northwind');
    $page->assertSeeIn(KEYBOARD_TEST_MESSAGE_SEARCH, 'the Northwind renewal');

    $page->keys(KEYBOARD_TEST_MESSAGE_SEARCH.' input[type="search"]', 'Enter');

    $page->assertMissing(KEYBOARD_TEST_MESSAGE_SEARCH);
    $page->assertVisible('[data-message-id="ks-0002"]');

    $focusReturnedToChat = $page->script(<<<'JS'
        (async () => {
            const root = document.querySelector('[data-chat-context="conversation"]');

            for (let i = 0; i < 40; i++) {
                if (root.contains(document.activeElement)) return 1;
                await new Promise((resolve) => setTimeout(resolve, 50));
            }

            return 0;
        })();
    JS);

    expect((int) $focusReturnedToChat)->toBe(1);
});

it('cancels an in-flight search jump on Esc and stops the walk', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $conversationId = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'Very deep history chat', $conversationId);

    $total = 300;
    keyboardTestSeedFiller($conversationId, $user, 'kc', $total, 'the zylophonic migration record');

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationId)
        ->assertSourceHas("filler line {$total}");

    $page->assertMissing('[data-message-id="kc-0002"]');

    $page->click(KEYBOARD_TEST_EDITOR)->keys(KEYBOARD_TEST_EDITOR, 'Control+f');
    $page->assertVisible(KEYBOARD_TEST_MESSAGE_SEARCH);

    $page->type(KEYBOARD_TEST_MESSAGE_SEARCH.' input[type="search"]', 'zylophonic');
    $page->assertSeeIn(KEYBOARD_TEST_MESSAGE_SEARCH, 'the zylophonic migration record');

    $page->keys(KEYBOARD_TEST_MESSAGE_SEARCH.' input[type="search"]', 'Enter');
    $page->keys(KEYBOARD_TEST_EDITOR, 'Escape');

    $page->wait(1);

    $loadedAfterGrace = (int) $page->script(<<<'JS'
        document.querySelectorAll('[data-message-id]').length
    JS);

    $page->wait(3);

    $loadedAfterFurtherWait = (int) $page->script(<<<'JS'
        document.querySelectorAll('[data-message-id]').length
    JS);

    expect($loadedAfterFurtherWait)->toBe($loadedAfterGrace);

    $page->assertMissing('[data-message-id="kc-0002"]');
    $page->assertMissing(KEYBOARD_TEST_MESSAGE_SEARCH);
});

it('reaches Escape from the real post-Enter focus, not just a targeted keypress', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $conversationId = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'Untargeted escape chat', $conversationId);

    $total = 300;
    keyboardTestSeedFiller($conversationId, $user, 'ke', $total, 'the flibbertigibbet quarterly digest');

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationId)
        ->assertSourceHas("filler line {$total}");

    $page->assertMissing('[data-message-id="ke-0002"]');

    $page->click(KEYBOARD_TEST_EDITOR)->keys(KEYBOARD_TEST_EDITOR, 'Control+f');
    $page->assertVisible(KEYBOARD_TEST_MESSAGE_SEARCH);

    $page->type(KEYBOARD_TEST_MESSAGE_SEARCH.' input[type="search"]', 'flibbertigibbet');
    $page->assertSeeIn(KEYBOARD_TEST_MESSAGE_SEARCH, 'the flibbertigibbet quarterly digest');

    $page->keys(KEYBOARD_TEST_MESSAGE_SEARCH.' input[type="search"]', 'Enter');

    $landed = $page->script(<<<'JS'
        (async () => {
            const isSearchInput = (el) => !!el?.closest?.(
                '[role="dialog"][aria-label="Search this conversation"]'
            );
            let el = document.activeElement;
            for (let i = 0; i < 30 && isSearchInput(el); i++) {
                await new Promise((resolve) => requestAnimationFrame(resolve));
                el = document.activeElement;
            }
            const insideRoot = !!el?.closest?.('[data-chat-context="conversation"]');
            el.dispatchEvent(new KeyboardEvent('keydown', {
                key: 'Escape',
                bubbles: true,
                cancelable: true,
            }));
            return { tag: el?.tagName, isBody: el === document.body, insideRoot };
        })();
    JS);

    expect($landed['insideRoot'])->toBeTrue();
    expect($landed['isBody'])->toBeFalse();

    $page->wait(1);

    $loadedAfterGrace = (int) $page->script(<<<'JS'
        document.querySelectorAll('[data-message-id]').length
    JS);

    $page->wait(3);

    $loadedAfterFurtherWait = (int) $page->script(<<<'JS'
        document.querySelectorAll('[data-message-id]').length
    JS);

    expect($loadedAfterFurtherWait)->toBe($loadedAfterGrace);

    $page->assertMissing('[data-message-id="ke-0002"]');
    $page->assertMissing(KEYBOARD_TEST_MESSAGE_SEARCH);
});

it('closes search on Esc without loading any history', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $conversationId = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'Escape search chat', $conversationId);
    keyboardTestInsertMessage($conversationId, $user, 'user', 'the only message');

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationId)
        ->assertSourceHas('the only message');

    $page->click(KEYBOARD_TEST_EDITOR)->keys(KEYBOARD_TEST_EDITOR, 'Control+f');
    $page->assertVisible(KEYBOARD_TEST_MESSAGE_SEARCH);

    $page->keys(KEYBOARD_TEST_MESSAGE_SEARCH.' input[type="search"]', 'Escape');

    $page->assertMissing(KEYBOARD_TEST_MESSAGE_SEARCH);
    $page->assertPathIs("/app/{$workspace->slug}/chats/{$conversationId}");
});

it('confirms before deleting a thumbs-down rating that has a saved category, and does nothing on cancel', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $conversationId = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'Feedback chat', $conversationId);
    keyboardTestInsertMessage($conversationId, $user, 'user', 'a question');
    keyboardTestInsertMessage($conversationId, $user, 'assistant', 'an unhelpful answer');

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationId)
        ->assertSourceHas('an unhelpful answer');

    $page->click('button[aria-label="Bad response"]');
    $page->click('button:has-text("Inaccurate")');
    $page->click('button:has-text("Submit")');
    $page->assertAttribute('button[aria-label="Bad response"]', 'aria-pressed', 'true');

    $page->script('window.confirm = () => false;');
    $page->click('button[aria-label="Bad response"]');
    $page->assertAttribute('button[aria-label="Bad response"]', 'aria-pressed', 'true');

    $page->script('window.confirm = () => true;');
    $page->click('button[aria-label="Bad response"]');
    $page->assertAttribute('button[aria-label="Bad response"]', 'aria-pressed', 'false');
});

it('does not ask for confirmation when toggling off a thumbs-up rating', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $conversationId = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'Thumbs up chat', $conversationId);
    keyboardTestInsertMessage($conversationId, $user, 'user', 'a question');
    keyboardTestInsertMessage($conversationId, $user, 'assistant', 'a helpful answer');

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationId)
        ->assertSourceHas('a helpful answer');

    $page->script('window.__confirmCalls = []; window.confirm = (m) => { window.__confirmCalls.push(m); return true; };');

    $page->click('button[aria-label="Good response"]');
    $page->assertAttribute('button[aria-label="Good response"]', 'aria-pressed', 'true');
    $page->click('button[aria-label="Good response"]');
    $page->assertAttribute('button[aria-label="Good response"]', 'aria-pressed', 'false');

    $calls = $page->script('window.__confirmCalls');
    expect($calls)->not->toContain('Remove this feedback? Your category and comment will be deleted.');
});

<?php

declare(strict_types=1);

use App\Models\User;
use App\Web\Chats\Controllers\ChatPageController;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Helpers\ChatBrowser;

mutates(ChatPageController::class);

it('restores a typed draft into the composer after a reload', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $conversationId = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'draft test', $conversationId);

    $editor = '[data-chat-context="conversation"] [contenteditable="true"]';
    $editorJson = json_encode($editor);
    $draftKeyJson = json_encode("chat.draft.{$conversationId}");

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationId)
        ->assertSourceHas('placeholder="Ask anything..."');

    $page->click($editor)->type($editor, 'draft survives reload');

    $page->assertScript("(() => localStorage.getItem({$draftKeyJson}) !== null)()");

    $page->refresh()->assertPresent($editor);

    $page->assertScript("(() => document.querySelector({$editorJson})?.textContent.trim() ?? null)()", 'draft survives reload');
});

it('keeps drafts scoped per conversation when switching between chats', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $conversationA = (string) Str::uuid7();
    $conversationB = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'chat a', $conversationA);
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'chat b', $conversationB);

    $editor = '[data-chat-context="conversation"] [contenteditable="true"]';
    $editorJson = json_encode($editor);
    $draftAKeyJson = json_encode("chat.draft.{$conversationA}");

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationA)
        ->assertSourceHas('placeholder="Ask anything..."');

    $page->click($editor)->type($editor, 'draft for chat a');

    $page->assertScript("(() => localStorage.getItem({$draftAKeyJson}) !== null)()");

    $page->navigate("/app/{$workspace->slug}/chats/{$conversationB}")
        ->assertPresent($editor);

    $page->assertScript("(() => document.querySelector({$editorJson})?.textContent.trim() ?? null)()", '');

    $page->navigate("/app/{$workspace->slug}/chats/{$conversationA}")
        ->assertPresent($editor);

    $page->assertScript("(() => document.querySelector({$editorJson})?.textContent.trim() ?? null)()", 'draft for chat a');
});

it('does not leak a pending draft timer across a real SPA conversation switch', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $conversationA = (string) Str::uuid7();
    $conversationB = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'chat a', $conversationA);
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'chat b', $conversationB);

    $editor = '[data-chat-context="conversation"] [contenteditable="true"]';
    $draftAKeyJson = json_encode("chat.draft.{$conversationA}");
    $draftBKeyJson = json_encode("chat.draft.{$conversationB}");

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationA)
        ->assertSourceHas('placeholder="Ask anything..."');

    $page->click($editor)->type($editor, 'fragment from conversation a');
    $page->click("nav[aria-label=\"Sidebar navigation\"] a[href*=\"{$conversationB}\"]")
        ->assertPathIs("/app/{$workspace->slug}/chats/{$conversationB}");

    $page->click($editor)->type($editor, 'fragment from conversation b');

    $page->wait(0.8);

    $draftA = $page->script(<<<JS
        (() => localStorage.getItem({$draftAKeyJson}))();
    JS);
    $draftB = $page->script(<<<JS
        (() => localStorage.getItem({$draftBKeyJson}))();
    JS);

    $draftALeakedBContent = $draftA !== null && str_contains($draftA, 'fragment from conversation b');
    expect($draftALeakedBContent)->toBeFalse();

    expect($draftB)->not->toBeNull();
    expect(str_contains((string) $draftB, 'fragment from conversation b'))->toBeTrue();
});

it('clears the draft once the message is actually sent', function (): void {
    Queue::fake();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $conversationId = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'draft test', $conversationId);

    $editorJson = json_encode('[data-chat-context="conversation"] [contenteditable="true"]');
    $draftKeyJson = json_encode("chat.draft.{$conversationId}");

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationId)
        ->assertSourceHas('placeholder="Ask anything..."');

    $resolveInterface = ChatBrowser::resolveInterface();

    $page->script(<<<JS
        (() => {
            {$resolveInterface}
            window.Echo = null;
            data.localEditor().setText('hello, then cleared');
            return true;
        })();
    JS);

    $page->assertScript("(() => localStorage.getItem({$draftKeyJson}) !== null)()");

    $page->script(<<<JS
        (() => {
            {$resolveInterface}
            data.sendMessage();
            return true;
        })();
    JS);

    $page->assertScript(<<<JS
        (() => {
            {$resolveInterface}
            return data.messages.find((m) => m.role === 'user')?.sendState ?? null;
        })()
    JS, 'sent');

    $afterSend = $page->script(<<<JS
        (() => localStorage.getItem({$draftKeyJson}))();
    JS);
    expect($afterSend)->toBeNull();

    $page->refresh()->assertSourceHas('placeholder="Ask anything..."');

    $page->assertScript("(() => document.querySelector({$editorJson})?.textContent.trim() ?? null)()", '');
});

it('clears the new-conversation draft bucket once the first message creates the conversation', function (): void {
    Queue::fake();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();

    $page = ChatBrowser::logIn($user, $workspace->slug)
        ->assertSourceHas('placeholder="Ask anything..."');

    $resolveInterface = ChatBrowser::resolveInterface();

    $page->script(<<<JS
        (() => {
            {$resolveInterface}
            window.Echo = null;
            data.localEditor().setText('first message ever');
            return data.conversationId;
        })();
    JS);

    $page->assertScript("(() => localStorage.getItem('chat.draft.new') !== null)()");

    $page->script(<<<JS
        (() => {
            {$resolveInterface}
            data.sendMessage();
            return true;
        })();
    JS);

    $page->assertScript(<<<JS
        (() => {
            {$resolveInterface}
            return data.messages.find((m) => m.role === 'user')?.sendState ?? null;
        })()
    JS, 'sent');

    $newConversationId = $page->script(<<<JS
        (() => {
            {$resolveInterface}
            return data.conversationId;
        })();
    JS);
    expect($newConversationId)->not->toBeNull();

    $leftoverNewDraft = $page->script(<<<'JS'
        (() => localStorage.getItem('chat.draft.new'))();
    JS);
    expect($leftoverNewDraft)->toBeNull();
});

it('keeps a message that waits in a new chat when its page is left before the server has made the chat', function (): void {
    Queue::fake();

    $user = User::factory()->withWorkspace()->create();
    $resolveInterface = ChatBrowser::resolveInterface();
    $page = ChatBrowser::logIn($user, $user->currentWorkspace->slug)->assertSourceHas('placeholder="Ask anything..."');

    $page->script(<<<JS
        (() => {
            {$resolveInterface}
            window.Echo = null;
            const real = window.fetch;
            window.fetch = async (...request) => {
                await new Promise((resolve) => { window.answer = resolve; });
                window.fetch = real;
                return real(...request);
            };
            window.left = data;
            data.localEditor().setText('sent at once');
            data.sendMessage();
            data.localEditor().setText('waits for its turn');
            data.sendMessage();
            data.destroy();
            window.answer();
        })();
    JS);

    $page->assertScript('window.left.messages.find((message) => message.role === "user").sendState', 'sent')
        ->assertScript('JSON.parse(localStorage.getItem("chat.draft.new")).document.content.map((part) => part.content[0].text)', ['waits for its turn']);
});

it('clears stored drafts and the message handed over from Home on sign out, and keeps other preferences', function (): void {
    $user = User::factory()->withWorkspace()->create();

    $page = visitAs($user, "/app/{$user->currentWorkspace->slug}/companies")->assertSee('No companies');

    $page->script("localStorage.setItem('chat.draft.new', '{}'); localStorage.setItem('chat:draft', 'unsent'); localStorage.setItem('theme', 'dark'); sessionStorage.setItem('chat:bootstrap', '{}');");

    $page->click(byRole('button', 'User menu'))
        ->click(byRole('button', 'Sign out'))
        ->assertPathIs('/app/login')
        ->assertVisible('[name=email]')
        ->assertScript("[localStorage.getItem('chat.draft.new'), localStorage.getItem('chat:draft'), sessionStorage.getItem('chat:bootstrap'), localStorage.getItem('theme')]", [null, null, null, 'dark'])
        ->assertNoJavaScriptErrors();
});

it('keeps stored drafts on the sign-in page when the session ended without a sign out', function (): void {
    $page = $this->visit('/app/login')->assertVisible('[name=email]');

    $page->script("localStorage.setItem('chat:draft', 'unsent');");

    $page->refresh()
        ->assertVisible('[name=email]')
        ->assertScript("localStorage.getItem('chat:draft') === 'unsent'");
});

<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\People;
use App\Models\User;
use App\Web\Chats\Controllers\ChatPanelController;
use Tests\Helpers\ChatBrowser;

mutates(ChatPanelController::class);

const SIDE_PANEL = '[data-chat-side-panel]';

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->home = "/app/{$this->workspace->slug}";
    $this->ask = byRole('button', 'Ask '.config('chat.assistant_name'));
    $this->meetsPanel = "(() => Math.round(document.querySelector('main').getBoundingClientRect().right) === Math.round(document.querySelector('[data-chat-side-panel]').getBoundingClientRect().left))()";
    $this->fillsWindow = "(() => Math.round(document.querySelector('main').getBoundingClientRect().right) === window.innerWidth)()";
});

it('keeps the side panel closed on the dashboard, where the message box has the focus', function (): void {
    visitAs($this->user, $this->home, 1440, 900)
        ->assertScript('document.activeElement?.closest("[data-chat-context=dashboard] [contenteditable=true]") !== null', true)
        ->assertPresent(SIDE_PANEL)
        ->assertMissing(SIDE_PANEL);
});

it('keeps the panel closed or open, as it was left, when the browser goes back', function (): void {
    visitAs($this->user, "{$this->home}/people", 1440, 900)
        ->click($this->ask)
        ->assertVisible(SIDE_PANEL)
        ->click(byRole('button', 'Close chat panel'))
        ->assertMissing(SIDE_PANEL)
        ->click(byRole('link', 'Companies'))
        ->assertSee('No companies')
        ->back()
        ->assertSee('No people')
        ->assertMissing(SIDE_PANEL)
        ->click($this->ask)
        ->assertVisible(SIDE_PANEL)
        ->click(byRole('link', 'Companies'))
        ->assertSee('No companies')
        ->assertVisible(SIDE_PANEL)
        ->back()
        ->assertSee('No people')
        ->assertVisible(SIDE_PANEL)
        ->assertNoJavaScriptErrors();
});

it('keeps the open panel docked and on the current record across navigation, and closes it on the dashboard', function (): void {
    Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Northwind Traders']);
    $greeting = SIDE_PANEL.' [data-chat-empty-greeting]';

    visitAs($this->user, "{$this->home}/companies", 1440, 900)
        ->click($this->ask)
        ->assertVisible(SIDE_PANEL)
        ->assertSeeIn($greeting, "Ask about a deal, a person, or what's overdue.")
        ->assertMissing(SIDE_PANEL.' [data-page-context]')
        ->assertScript('document.activeElement?.closest("[data-chat-side-panel] [data-chat-composer] [contenteditable=true]") !== null', true)
        ->click(byRole('link', 'Northwind Traders Open preview'))
        ->assertVisible(byRole('heading', 'Record info'))
        ->assertVisible(SIDE_PANEL)
        ->assertScript($this->meetsPanel, true)
        ->assertSeeIn(SIDE_PANEL.' [data-page-context]', 'Northwind Traders')
        ->assertSeeIn($greeting, 'Ask about this record, or anything else in your CRM.')
        ->click(byRole('link', 'Home'))
        ->assertPathIs($this->home)
        ->assertMissing(SIDE_PANEL)
        ->assertScript($this->fillsWindow, true)
        ->assertNoJavaScriptErrors();
});

it('stays open, docked beside the page, when a chat is picked from its history', function (): void {
    $conversationId = ChatBrowser::seedConversation($this->user, $this->workspace->getKey(), 'Acme onboarding');
    ChatBrowser::seedSequencedMessages($conversationId, $this->user, 1, now()->subDay(), 'pick');

    visitAs($this->user, "{$this->home}/people", 1440, 900)
        ->click($this->ask)
        ->assertVisible(SIDE_PANEL)
        ->assertScript($this->meetsPanel, true)
        ->click(byRole('button', 'View history'))
        ->click(byRole('button', 'Acme onboarding'))
        ->assertSeeIn(SIDE_PANEL, 'Seeded message 0001')
        ->assertVisible(SIDE_PANEL)
        ->assertPathIs("{$this->home}/people")
        ->assertScript($this->meetsPanel, true)
        ->assertNoJavaScriptErrors();
});

it('covers the page instead of docking below the xl breakpoint', function (): void {
    visitAs($this->user, "{$this->home}/people", 1100, 900)
        ->click($this->ask)
        ->assertVisible(SIDE_PANEL)
        ->assertScript($this->fillsWindow, true)
        ->assertNoJavaScriptErrors();
});

it('keeps the chat history inside a phone viewport', function (): void {
    ChatBrowser::seedConversation($this->user, $this->workspace->getKey(), 'Acme onboarding with a title longer than the screen of a phone is wide');
    $person = People::factory()->recycle([$this->user, $this->workspace])->create();
    $history = '[data-history-menu]';

    $page = visitAs($this->user, "{$this->home}/people/{$person->getKey()}", 320, 640)
        ->click(byRole('button', 'More actions'))
        ->click(byRole('menuitem', __('filament/record-page.phone.ask', ['name' => config('chat.assistant_name')])))
        ->assertVisible(SIDE_PANEL)
        ->click(byRole('button', 'View history'))
        ->assertSeeIn($history, 'Acme onboarding')
        ->wait(0.4);

    $sheet = boxOf($page, $history);
    $row = boxOf($page, "{$history} >> [data-history-row]");

    expect($sheet['x'])->toBeGreaterThanOrEqual(0)
        ->and($sheet['x'] + $sheet['width'])->toBeLessThanOrEqual(320)
        ->and($sheet['y'])->toBeGreaterThanOrEqual(0)
        ->and($sheet['y'] + $sheet['height'])->toBeLessThanOrEqual(640)
        ->and($row['x'])->toBeGreaterThanOrEqual($sheet['x'])
        ->and($row['x'] + $row['width'])->toBeLessThanOrEqual($sheet['x'] + $sheet['width']);

    $page->assertNoJavaScriptErrors();
});

it('announces the chat history as a dialog of that name', function (): void {
    visitAs($this->user, "{$this->home}/people", 1440, 900)
        ->click($this->ask)
        ->click(byRole('button', 'View history'))
        ->assertVisible('[data-history-menu]')
        ->assertVisible(byRole('dialog', 'Chat history'));
});

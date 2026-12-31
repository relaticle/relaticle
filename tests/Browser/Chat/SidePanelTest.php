<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\People;
use App\Models\User;
use App\Web\Chats\Controllers\ChatPanelController;
use Illuminate\Support\Facades\DB;

mutates(ChatPanelController::class);

it('renders the side panel on the dashboard', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();

    visitAs($user, "/app/{$workspace->slug}")
        ->assertSourceHas('data-chat-side-panel')
        ->assertScript('document.activeElement?.closest("[data-chat-context=dashboard] [contenteditable=true]") !== null', true);
});

it('stays closed when the browser goes back to a page where it was closed', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $assistantName = config('chat.assistant_name');

    $page = visitAs($user, "/app/{$workspace->slug}")
        ->click('a.fi-sidebar-item-btn[href$="/people"]')
        ->waitForText('No people')
        ->click("button[aria-label=\"Ask {$assistantName}\"]")
        ->assertVisible('[data-chat-side-panel]')
        ->click('[data-chat-side-panel] button[aria-label="Close chat panel"]')
        ->wait(0.5)
        ->assertMissing('[data-chat-side-panel]')
        ->click('a.fi-sidebar-item-btn[href$="/companies"]')
        ->waitForText('No companies')
        ->back()
        ->waitForText('No people')
        ->wait(0.5);

    $page->assertMissing('[data-chat-side-panel]');
});

it('keeps an open panel open when the browser goes back', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $assistantName = config('chat.assistant_name');

    $page = visitAs($user, "/app/{$workspace->slug}")
        ->click('a.fi-sidebar-item-btn[href$="/people"]')
        ->waitForText('No people')
        ->click("button[aria-label=\"Ask {$assistantName}\"]")
        ->assertVisible('[data-chat-side-panel]');

    $page->script("window.Livewire.navigate('/app/{$workspace->slug}/companies')");

    $page->waitForText('No companies')
        ->assertVisible('[data-chat-side-panel]')
        ->back()
        ->waitForText('No people')
        ->assertVisible('[data-chat-side-panel]');
});

it('keeps the open panel docked and on the current record across navigation, and closes it on the dashboard', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $company = Company::factory()->recycle([$user, $workspace])->create(['name' => 'Northwind Traders']);
    $assistantName = config('chat.assistant_name');

    $pageContextLabel = 'Alpine.$data(document.querySelector("[data-chat-side-panel] [data-chat-context=side-panel]")).pageContextLabel';

    $greeting = '[data-chat-side-panel] [data-chat-empty-greeting]';

    $page = visitAs($user, "/app/{$workspace->slug}/people", 1440, 900)
        ->click("button[aria-label=\"Ask {$assistantName}\"]")
        ->assertVisible('[data-chat-side-panel]')
        ->assertSeeIn($greeting, "Ask about a deal, a person, or what's overdue.")
        ->assertScript('document.activeElement?.closest("[data-chat-side-panel] [data-chat-composer] [contenteditable=true]") !== null', true);

    $page->script("window.Livewire.navigate('/app/{$workspace->slug}/companies/{$company->getKey()}')");

    $page->waitForText('Record info')
        ->assertVisible('[data-chat-side-panel]')
        ->assertScript('document.documentElement.classList.contains("fi-chat-docked")', true)
        ->assertScript($pageContextLabel, 'Northwind Traders')
        ->assertSeeIn($greeting, 'Ask about this record, or anything else in your CRM.');

    $page->script("window.Livewire.navigate('/app/{$workspace->slug}')");

    $page->waitForText($assistantName)
        ->assertMissing('[data-chat-side-panel]')
        ->assertScript('document.documentElement.classList.contains("fi-chat-docked")', false)
        ->assertNoJavaScriptErrors();
});

it('stays open, docked beside the page, when a chat is picked from its history', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $assistantName = config('chat.assistant_name');

    DB::table('agent_conversations')->insert([
        'id' => 'side-panel-pick',
        'participant_type' => 'user',
        'participant_id' => $user->getKey(),
        'workspace_id' => $workspace->getKey(),
        'title' => 'Acme onboarding',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $contentMeetsPanel = <<<'JS'
        (() => {
            const wrapper = document.querySelector('.fi-app-main-wrapper');
            const contentEnd = wrapper.getBoundingClientRect().right - parseFloat(getComputedStyle(wrapper).paddingRight);

            return Math.round(contentEnd) === Math.round(document.querySelector('[data-chat-side-panel]').getBoundingClientRect().left);
        })()
    JS;

    $page = visitAs($user, "/app/{$workspace->slug}/people", 1440, 900)
        ->click("button[aria-label=\"Ask {$assistantName}\"]")
        ->assertVisible('[data-chat-side-panel]')
        ->assertScript($contentMeetsPanel)
        ->click('[data-chat-side-panel] button[aria-label="View history"]')
        ->click('[data-chat-side-panel] span[title="Acme onboarding"]');

    $page->assertScript('Alpine.$data(document.querySelector("[data-chat-side-panel]")).$wire.conversationId', 'side-panel-pick')
        ->assertScript(<<<'JS'
            (() => {
                const panel = document.querySelector('[data-chat-side-panel]');

                return Alpine.$data(panel).open && getComputedStyle(panel).display !== 'none';
            })()
        JS)
        ->assertScript($contentMeetsPanel)
        ->assertNoJavaScriptErrors();
});

it('covers the page instead of docking below the xl breakpoint', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $assistantName = config('chat.assistant_name');

    visitAs($user, "/app/{$workspace->slug}/people", 1100, 900)
        ->click("button[aria-label=\"Ask {$assistantName}\"]")
        ->assertVisible('[data-chat-side-panel]')
        ->assertScript('getComputedStyle(document.querySelector(".fi-app-main-wrapper")).paddingRight', '0px');
});

it('keeps the history popover inside a phone viewport', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $person = People::factory()->recycle([$user, $workspace])->create();
    $ask = __('filament/record-page.phone.ask', ['name' => config('chat.assistant_name')]);

    $page = visitAs($user, "/app/{$workspace->slug}/people/{$person->getKey()}", 320, 640)
        ->click('.fi-phone-heading-end button >> nth=-1')
        ->click(".fi-dropdown-list-item:has-text(\"{$ask}\"):visible")
        ->assertVisible('[data-chat-side-panel]')
        ->click('[data-chat-side-panel] button[aria-label="View history"]')
        ->assertVisible('[data-chat-side-panel] [role="dialog"][aria-label="Chat history"]');

    $popover = json_decode((string) $page->script(<<<'JS'
        (() => {
            const box = document.querySelector('[data-chat-side-panel] [role="dialog"][aria-label="Chat history"]').getBoundingClientRect();

            return JSON.stringify({ left: box.left, right: box.right, viewport: window.innerWidth });
        })();
    JS), true, 512, JSON_THROW_ON_ERROR);

    expect($popover['left'])->toBeGreaterThanOrEqual(8)
        ->and($popover['right'])->toBeLessThanOrEqual($popover['viewport'] - 8);
});

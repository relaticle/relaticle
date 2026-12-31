<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Providers\AppServiceProvider;

mutates(AppServiceProvider::class);

const OPEN_SHEET = "[...document.querySelectorAll('.fi-dropdown-panel[x-ref=panel]')].find((panel) => panel.style.display === 'block')";

const BULK_MORE_TRIGGER = '.fi-bulk-bar .fi-dropdown-trigger';

const MODAL_SPANS_SCREEN = "(() => { const r = document.querySelector('.fi-modal-open .fi-modal-window').getBoundingClientRect(); return r.left === 0 && Math.round(r.right) === innerWidth; })()";

const SHEET_HOLDS_BOTTOM_EDGE = '(() => '.OPEN_SHEET.'.contains(document.elementFromPoint(innerWidth / 2, innerHeight - 4)))()';

function phoneCompaniesPage(User $user): mixed
{
    $workspace = $user->ownedWorkspaces()->first();

    Company::factory()->count(2)->recycle([$user, $workspace])->create();

    return visitAs($user, "/app/{$workspace->slug}/companies", 393, 852);
}

function startSelecting(mixed $page): mixed
{
    return $page->click('[data-phone-tools]')
        ->wait(0.3)
        ->click('[data-tool=select]')
        ->wait(0.3)
        ->click('.fi-ta-row:first-of-type')
        ->wait(0.3);
}

it('goes from a list to its record and back to Records with the tab still marked', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();

    phoneCompaniesPage($user)
        ->assertVisible('.fi-bottom-nav')
        ->assertScript("document.querySelector('.fi-bottom-nav [aria-current]').getAttribute('href').endsWith('/records')", true)
        ->click('.fi-ta-row:first-of-type')
        ->assertPathContains("/app/{$workspace->slug}/companies/")
        ->assertScript("document.querySelector('.fi-bottom-nav .fi-active').getAttribute('href').endsWith('/records')", true)
        ->wait(1.5)
        ->navigate("/app/{$workspace->slug}/companies")
        ->click('.fi-phone-back')
        ->assertPathIs("/app/{$workspace->slug}/records")
        ->assertNoJavaScriptErrors();
});

it('keeps a workspace name of any length on one line beside the Home buttons', function (string $name): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $workspace->forceFill(['name' => $name])->save();

    visitAs($user, "/app/{$workspace->slug}", 320, 568)
        ->assertScript("document.querySelector('.fi-phone-home-only .fi-tenant-menu-trigger').offsetHeight", 44)
        ->assertScript("document.querySelector('.fi-phone-home-only .fi-tenant-menu-trigger-tenant-name').getBoundingClientRect().right < document.querySelector('div.fi-phone-home-only.items-center').getBoundingClientRect().left", true);
})->with(['Halden Solar', 'Internationale Handelsgesellschaft Donaudampfschifffahrt']);

it('closes the tablet drawer on Escape', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();

    phoneCompaniesPage($user)
        ->resize(768, 1024)
        ->click('.fi-topbar-open-sidebar-btn')
        ->assertScript("Alpine.store('sidebar').isOpen", true)
        ->keys('#fi-main-sidebar nav a >> nth=0', 'Escape')
        ->assertScript("Alpine.store('sidebar').isOpen", false)
        ->assertNoJavaScriptErrors();
});

it('closes the tablet drawer from a 44px close button in its header', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();

    phoneCompaniesPage($user)
        ->resize(768, 1024)
        ->click('.fi-topbar-open-sidebar-btn')
        ->assertScript("Alpine.store('sidebar').isOpen", true)
        ->assertScript("(() => { const box = document.querySelector('.fi-sidebar-drawer-close-btn').getBoundingClientRect(); return Math.round(box.width) >= 44 && Math.round(box.height) >= 44 && document.elementFromPoint(box.left + box.width / 2, box.top + box.height / 2).closest('.fi-sidebar-drawer-close-btn') !== null; })()", true)
        ->click('.fi-sidebar-drawer-close-btn')
        ->assertScript("Alpine.store('sidebar').isOpen", false)
        ->assertNoJavaScriptErrors();
});

it('shows the drawer close button wherever the sidebar is a drawer and hides it on desktop', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $closeButtonDisplay = "getComputedStyle(document.querySelector('.fi-sidebar-drawer-close-btn')).display";

    $page = phoneCompaniesPage($user)->resize(768, 1024);
    $page->script("Alpine.store('sidebar').open()");

    expect($page->script($closeButtonDisplay))->not->toBe('none');

    $page->resize(1440, 900);

    expect($page->script($closeButtonDisplay))->toBe('none');
});

it('keeps the drawer search reachable with the getting started checklist on a tablet', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();

    $workspace = $user->ownedWorkspaces()->first();
    $page = phoneCompaniesPage($user);
    $page->script("localStorage.setItem('activation-checklist:open', 'true')");

    $page->resize(768, 1024)
        ->navigate("/app/{$workspace->slug}/companies")
        ->click('.fi-topbar-open-sidebar-btn')
        ->assertScript("(() => { const search = document.querySelector('.fi-sidebar-search input').getBoundingClientRect(); return document.elementFromPoint(search.x + search.width / 2, search.y + search.height / 2).closest('.fi-sidebar-search') !== null; })()", true)
        ->assertNoJavaScriptErrors();
});

it('keeps the tab bar and the phone controls off wider screens', function (int $width): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();

    visitAs($user, "/app/{$workspace->slug}/companies", $width, 900)
        ->assertScript("[...document.querySelectorAll('.fi-bottom-nav, .fi-phone-back, .fi-phone-views-btn, [data-phone-tools]')].some((control) => control.checkVisibility())", false)
        ->assertVisible('.fi-view-switcher')
        ->click('.fi-topbar .fi-user-menu-trigger')
        ->assertVisible('.fi-user-menu .fi-dropdown-panel a[href$="/settings/profile"]')
        ->assertMissing('.fi-user-menu .fi-dropdown-panel a[href$="/settings/all"]')
        ->assertNoJavaScriptErrors();
})->with([640, 1440]);

it('keeps the tab bar, the rows and the sheets when a phone turns on its side', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();

    phoneCompaniesPage($user)
        ->resize(852, 393)
        ->assertVisible('.fi-bottom-nav')
        ->assertMissing('.fi-topbar-open-sidebar-btn')
        ->click('[data-phone-tools]')
        ->wait(0.4)
        ->assertScript("(() => { const r = document.querySelector('[data-sheet][data-open=true]').getBoundingClientRect(); return r.width === innerWidth && Math.round(r.bottom) === innerHeight; })()", true)
        ->assertNoJavaScriptErrors();
});

it('starts the next page of a list at its top', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();

    Company::factory()->count(30)->recycle([$user, $workspace])->create();

    phoneCompaniesPage($user)
        ->click('.fi-ta-main > .fi-pagination .fi-pagination-next-btn')
        ->assertVisible('.fi-ta-main > .fi-pagination .fi-pagination-previous-btn')
        ->assertScript('scrollY', 0)
        ->assertNoJavaScriptErrors();
});

it('opens the bulk bar\'s More menu as a sheet along the bottom edge of a phone', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();

    startSelecting(phoneCompaniesPage($user))
        ->click(BULK_MORE_TRIGGER)
        ->wait(0.5)
        ->assertScript('(() => { const r = '.OPEN_SHEET.'.getBoundingClientRect(); return r.left === 0 && r.right === innerWidth && Math.round(r.bottom) === innerHeight; })()', true)
        ->assertScript(SHEET_HOLDS_BOTTOM_EDGE, true)
        ->assertScript('getComputedStyle(document.documentElement).overflowY', 'hidden')
        ->assertNoJavaScriptErrors();
});

it('keeps a sheet opened on a record page above the tab bar', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $person = People::factory()->recycle([$user, $workspace])->create();
    Task::factory()->recycle([$user, $workspace])->create()->people()->attach($person);

    visitAs($user, "/app/{$workspace->slug}/people/{$person->getKey()}", 393, 852)
        ->click('.fi-record-pane .fi-tabs-item:nth-child(3)')
        ->click('.fi-record-pane .fi-ta-row .fi-ta-actions .fi-dropdown-trigger')
        ->wait(0.5)
        ->assertScript(SHEET_HOLDS_BOTTOM_EDGE, true)
        ->assertNoJavaScriptErrors();
});

it('closes the sheet on a tap outside it without opening the record underneath', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();

    startSelecting(phoneCompaniesPage($user))
        ->click(BULK_MORE_TRIGGER)
        ->assertScript(OPEN_SHEET.' !== undefined', true)
        ->click('.fi-ta-row:nth-of-type(2) a.fi-ta-col >> nth=0')
        ->wait(0.5)
        ->assertScript(OPEN_SHEET.' === undefined', true)
        ->assertPathIs("/app/{$workspace->slug}/companies")
        ->assertNoJavaScriptErrors();
});

it('docks a confirmation dialog to the bottom edge of a phone, edge to edge on a wide one', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();

    startSelecting(phoneCompaniesPage($user)->resize(480, 852))
        ->click(BULK_MORE_TRIGGER)
        ->click(".fi-dropdown-panel[style*='display: block'] .fi-dropdown-list-item:last-child")
        ->assertVisible('.fi-modal-open .fi-modal-window')
        ->wait(0.5)
        ->assertScript("Math.round(document.querySelector('.fi-modal-open .fi-modal-window').getBoundingClientRect().bottom) === innerHeight", true)
        ->assertScript(MODAL_SPANS_SCREEN, true)
        ->assertNoJavaScriptErrors();
});

it('centres a notification across a phone screen', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();

    $page = phoneCompaniesPage($user)->resize(440, 956);

    $page->script("new FilamentNotification().title('Saved').success().send()");

    $page->wait(0.5)
        ->assertScript('(() => { const toast = document.querySelector(".fi-no-notification").getBoundingClientRect(); return Math.round(toast.left) === Math.round(innerWidth - toast.right); })()', true)
        ->assertNoJavaScriptErrors();
});

it('ticks rows while selecting and opens them again after Cancel', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $checked = "document.querySelectorAll('.fi-ta-record-checkbox:checked').length";

    startSelecting(phoneCompaniesPage($user))
        ->assertScript($checked, 1)
        ->assertPathIs("/app/{$workspace->slug}/companies")
        ->click('.fi-phone-selecting button:first-child')
        ->assertScript($checked, 0)
        ->click('.fi-ta-row:first-of-type')
        ->assertPathContains("/app/{$workspace->slug}/companies/")
        ->assertNoJavaScriptErrors();
});

it('steps from the tools sheet to the sort sheet and back, then closes on Escape', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $openSheet = "document.querySelector('[data-sheet][data-open=true] .fi-sheet-title')?.textContent.trim() ?? null";

    phoneCompaniesPage($user)
        ->click('[data-phone-tools]')
        ->assertScript($openSheet, __('filament/panel.phone.tools'))
        ->click('[data-tool=sort]')
        ->assertScript($openSheet, __('filament/panel.tables.filters.sort_by'))
        ->click('[data-sheet][data-open=true] .fi-sheet-back')
        ->assertScript($openSheet, __('filament/panel.phone.tools'))
        ->keys('[data-sheet][data-open=true] [data-tool=filter]', 'Escape')
        ->assertScript($openSheet, null)
        ->assertNoJavaScriptErrors();
});

it('asks before it closes a form somebody has typed in, and keeps the text', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $isOpen = "document.querySelector('.fi-modal-open .fi-modal-window') !== null";

    phoneCompaniesPage($user)
        ->click('.fi-phone-heading-end .fi-phone-bar-btn:last-child')
        ->wait(0.6)
        ->fill('.fi-modal-open input[type=text] >> nth=0', 'Halden Solar')
        ->click('.fi-modal-open .fi-modal-close-btn')
        ->assertVisible('#discard-changes')
        ->click('#discard-changes button[value=keep]')
        ->assertScript($isOpen, true)
        ->assertScript("[...document.querySelectorAll('.fi-modal-open input[type=text]')].some((input) => input.value === 'Halden Solar')", true)
        ->click('.fi-modal-open .fi-modal-close-btn')
        ->click('#discard-changes button[value=discard]')
        ->wait(0.6)
        ->assertScript($isOpen, false)
        ->assertNoJavaScriptErrors();
});

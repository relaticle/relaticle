<?php

declare(strict_types=1);

use App\Enums\CrmEntity;
use App\Models\Company;
use App\Models\User;
use App\Web\Records\Controllers\RecordTableController;
use Pest\Browser\Api\AwaitableWebpage;

mutates(RecordTableController::class);

beforeEach(function (): void {
    $this->withVite();

    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->ownedWorkspaces()->first();
    Company::factory()->recycle([$this->user, $this->workspace])->count(3)->create();
});

function addItems(): string
{
    return '[...document.querySelectorAll(`[role=group][aria-label="View settings"] button[aria-label^="Show "]`)].filter((item) => item.checkVisibility()).map((item) => item.getAttribute("aria-label").slice(5))';
}

function addSearch(): string
{
    return inRole('group', 'View settings', byPlaceholder('Search company attributes…'));
}

function addAttributeButton(): string
{
    return inRole('group', 'View settings', byRole('button', 'Add attribute to view'));
}

function openAddPanel(AwaitableWebpage $page): AwaitableWebpage
{
    return openViewSettings($page)
        ->click(addAttributeButton())
        ->assertVisible(addSearch());
}

it('opens the add attribute panel in place of the list with a focused search and every hidden attribute', function (): void {
    hideListColumns($this->user, $this->workspace, CrmEntity::Company, 'accountOwner.name', 'created_at');
    $page = openViewSettings(companiesTable($this->user, $this->workspace->slug))->wait(0.3);
    $width = boxOf($page, byRole('group', 'View settings'))['width'];

    $page->click(addAttributeButton())
        ->assertFocused(addSearch())
        ->assertVisible(inRole('group', 'View settings', byRole('button', 'Back')))
        ->assertScript(settingsOrder(), [])
        ->assertScript(addItems(), ['Account Owner', 'Creation Date', 'Deleted at'])
        ->assertCount('[role=group][aria-label="View settings"] button[aria-label^="Show "] svg', 3)
        ->assertDontSee('No attribute matches your search')
        ->type(addSearch(), 'zzzz-no-match')
        ->assertScript(addItems(), [])
        ->assertSee('No attribute matches your search')
        ->assertNoJavaScriptErrors();

    expect(boxOf($page, byRole('group', 'View settings'))['width'])->toBe($width);
});

it('narrows the add attribute list as the member types, in any case and anywhere in the label', function (): void {
    hideListColumns($this->user, $this->workspace, CrmEntity::Company, 'accountOwner.name', 'creator.name', 'created_at');

    openAddPanel(companiesTable($this->user, $this->workspace->slug))
        ->assertScript(addItems(), ['Account Owner', 'Created By', 'Creation Date', 'Deleted at'])
        ->type(addSearch(), 'REAT')
        ->assertScript(addItems(), ['Created By', 'Creation Date'])
        ->type(addSearch(), 'n d')
        ->assertScript(addItems(), ['Creation Date'])
        ->assertNoJavaScriptErrors();
});

it('moves through the add attribute results with the arrow keys and picks with Enter', function (): void {
    hideListColumns($this->user, $this->workspace, CrmEntity::Company, 'accountOwner.name', 'created_at');

    openAddPanel(companiesTable($this->user, $this->workspace->slug))
        ->keys(addSearch(), 'ArrowDown')
        ->assertScript(focusedName(), 'Show Account Owner')
        ->keys(':focus', 'ArrowDown')
        ->assertScript(focusedName(), 'Show Creation Date')
        ->keys(':focus', ['ArrowUp', 'ArrowUp'])
        ->assertFocused(addSearch())
        ->keys(':focus', ['ArrowDown', 'ArrowDown', 'Enter'])
        ->assertPresent(columnHeader('created_at'))
        ->assertNotPresent(columnHeader('accountOwner.name'))
        ->assertNoJavaScriptErrors();
});

it('picks the first match with Enter from the search input and keeps the panel open with the search', function (): void {
    hideListColumns($this->user, $this->workspace, CrmEntity::Company, 'accountOwner.name', 'created_at');

    openAddPanel(companiesTable($this->user, $this->workspace->slug))
        ->type(addSearch(), 'cr')
        ->keys(addSearch(), 'Enter')
        ->assertScript(headerOrder().'.at(-1)', 'created_at')
        ->assertValue(addSearch(), 'cr')
        ->assertFocused(addSearch())
        ->assertScript(addItems(), [])
        ->type(addSearch(), '')
        ->assertScript(addItems(), ['Account Owner', 'Deleted at'])
        ->assertNoJavaScriptErrors();
});

it('shows the picked attribute at the end of the list when the member goes back', function (): void {
    hideListColumns($this->user, $this->workspace, CrmEntity::Company, 'accountOwner.name', 'created_at');

    openAddPanel(companiesTable($this->user, $this->workspace->slug))
        ->click(byRole('button', 'Show Account Owner'))
        ->assertScript(headerOrder().'.at(-1)', 'accountOwner.name')
        ->assertScript(addItems(), ['Creation Date', 'Deleted at'])
        ->click(inRole('group', 'View settings', byRole('button', 'Back')))
        ->assertFocused(addAttributeButton())
        ->assertScript(settingsOrder().'.at(-1)', 'accountOwner.name')
        ->assertNoJavaScriptErrors();
});

it('says every attribute is in the view when none is hidden', function (): void {
    hideListColumns($this->user, $this->workspace, CrmEntity::Company, 'accountOwner.name', 'created_at');
    $page = openAddPanel(companiesTable($this->user, $this->workspace->slug));
    $shown = count($page->script(headerOrder()));

    foreach ([$shown + 1, $shown + 2, $shown + 3] as $columns) {
        $page->keys(addSearch(), 'Enter')->assertScript(headerOrder().'.length', $columns);
    }

    $page->assertSee('Every attribute is already in this view')
        ->assertScript(addItems(), [])
        ->assertNoJavaScriptErrors();
});

it('goes back to the list on Escape, closes view settings on a second Escape and reopens on the list', function (): void {
    openAddPanel(companiesTable($this->user, $this->workspace->slug))
        ->type(addSearch(), 'abc')
        ->keys(addSearch(), 'Escape')
        ->assertFocused(addAttributeButton())
        ->assertMissing(addSearch())
        ->keys(':focus', 'Escape')
        ->assertMissing(byRole('group', 'View settings'))
        ->assertFocused(byRole('button', 'View settings'))
        ->click(byRole('button', 'View settings'))
        ->assertVisible(settingsRow('created_at'))
        ->assertMissing(addSearch())
        ->assertNoJavaScriptErrors();
});

it('reopens view settings on the list after closing it from the add panel', function (): void {
    openAddPanel(companiesTable($this->user, $this->workspace->slug))
        ->type(addSearch(), 'abc')
        ->click(byRole('button', 'View settings'))
        ->assertMissing(byRole('group', 'View settings'))
        ->click(byRole('button', 'View settings'))
        ->assertVisible(settingsRow('created_at'))
        ->click(addAttributeButton())
        ->assertValue(addSearch(), '')
        ->assertNoJavaScriptErrors();
});

it('picks a column once however fast the member presses Enter', function (): void {
    hideListColumns($this->user, $this->workspace, CrmEntity::Company, 'accountOwner.name', 'created_at');
    $page = openAddPanel(companiesTable($this->user, $this->workspace->slug))
        ->type(addSearch(), 'Creation Date')
        ->assertScript(addItems(), ['Creation Date']);

    $page->script('(() => { for (let press = 0; press < 2; press++) { document.activeElement.dispatchEvent(new KeyboardEvent("keydown", { key: "Enter", bubbles: true, cancelable: true })); } return true; })()');

    $page->assertPresent(columnHeader('created_at'))
        ->wait(1)
        ->assertScript(headerOrder().'.filter((column) => column === "created_at").length', 1)
        ->assertNotPresent(columnHeader('accountOwner.name'))
        ->assertNoJavaScriptErrors();
});

it('adds one attribute for an Enter that is held down', function (): void {
    hideListColumns($this->user, $this->workspace, CrmEntity::Company, 'accountOwner.name', 'created_at');
    $page = openAddPanel(companiesTable($this->user, $this->workspace->slug))
        ->assertScript(addItems(), ['Account Owner', 'Creation Date', 'Deleted at']);

    $page->script('(async () => { for (const repeat of [false, true, true]) { document.activeElement.dispatchEvent(new KeyboardEvent("keydown", { key: "Enter", repeat, bubbles: true, cancelable: true })); await new Promise((resolve) => setTimeout(resolve, 30)); } return true; })()');

    $page->assertPresent(columnHeader('accountOwner.name'))
        ->wait(1)
        ->assertScript(addItems(), ['Creation Date', 'Deleted at'])
        ->assertNotPresent(columnHeader('created_at'))
        ->assertNoJavaScriptErrors();
});

it('leaves the search unfocused on a phone, at 16px, and after a pick', function (): void {
    hideListColumns($this->user, $this->workspace, CrmEntity::Company, 'accountOwner.name', 'created_at');
    $isSearchFocused = 'document.activeElement.matches("input")';

    openAddPanel(visitAs($this->user, "/app/{$this->workspace->slug}/companies", 390, 700))
        ->wait(0.5)
        ->assertScript($isSearchFocused, false)
        ->assertScript('getComputedStyle(document.querySelector(`[role=group][aria-label="View settings"] input`)).fontSize', '16px')
        ->click(byRole('button', 'Show Creation Date'))
        ->assertScript(addItems(), ['Account Owner', 'Deleted at'])
        ->wait(0.5)
        ->assertScript($isSearchFocused, false)
        ->assertNoJavaScriptErrors();
});

it('scrolls the add attribute list on a phone and keeps the search on screen', function (): void {
    hideListColumns($this->user, $this->workspace, CrmEntity::Company, 'accountOwner.name', 'creator.name', 'created_at', 'updated_at', 'custom_attributes.icp', 'custom_attributes.domains', 'custom_attributes.linkedin');
    $list = 'document.querySelector(`[role=group][aria-label="View settings"] button[aria-label^="Show "]`).parentElement';
    $fits = fn (string $selector): string => sprintf('(() => { const box = document.querySelector(`%s`).getBoundingClientRect(); return box.left >= 0 && box.right <= innerWidth && box.top >= 0 && box.bottom <= innerHeight; })()', $selector);
    $page = openAddPanel(visitAs($this->user, "/app/{$this->workspace->slug}/companies", 390, 460));

    foreach ([390, 360] as $width) {
        $page->resize($width, 460)
            ->wait(0.5)
            ->assertScript($fits('[role=group][aria-label="View settings"]'), true)
            ->assertScript("{$list}.scrollHeight > {$list}.clientHeight", true);
        $page->script("{$list}.scrollTop = {$list}.scrollHeight");

        $page->assertScript("{$list}.scrollTop > 0", true)
            ->assertScript($fits('[role=group][aria-label="View settings"] input'), true)
            ->assertScript('document.documentElement.scrollWidth <= innerWidth', true);
    }

    $page->assertNoJavaScriptErrors();
});

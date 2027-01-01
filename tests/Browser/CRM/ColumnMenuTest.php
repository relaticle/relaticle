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

function checkedSort(): string
{
    return '[...document.querySelectorAll("[role=menuitemradio]")].filter((item) => item.getAttribute("aria-checked") === "true" && item.querySelector("[data-slot$=indicator] svg")?.checkVisibility()).map((item) => item.textContent.trim())';
}

function focusedMenuItem(): string
{
    return '(() => { const item = document.activeElement; return item.matches("[role^=menuitem]") ? item.textContent.trim() : null; })()';
}

function stepToMenuItem(AwaitableWebpage $page, string $item): AwaitableWebpage
{
    for ($steps = 0; $steps < 8 && $page->script(focusedMenuItem()) !== $item; $steps++) {
        $page->keys(':focus', 'ArrowDown');
    }

    return $page->assertScript(focusedMenuItem(), $item);
}

it('moves and hides a column from its handle menu and keeps it after a reload', function (): void {
    $page = companiesTable($this->user, $this->workspace->slug);
    $order = $page->script(headerOrder());

    openMenuOf($page, 'creator.name')
        ->click(columnMenuItem('moveRight'))
        ->assertScript(headerOrder().'.slice(0, 4)', ['name', 'accountOwner.name', 'created_at', 'creator.name']);

    openMenuOf($page, 'accountOwner.name')
        ->click(columnMenuItem('hide'))
        ->assertMissing(columnHeader('accountOwner.name'));
    waitUntil($page, '('.focusedColumn().') === "name"');

    waitForDatabase($page, fn (): bool => in_array(['type' => 'column', 'name' => 'accountOwner.name', 'isToggled' => false], savedTable($this->user)->columns ?? [], false));

    $page->refresh()
        ->assertVisible(columnTrigger('creator.name'))
        ->assertScript(headerOrder(), ['name', 'created_at', 'creator.name', ...array_slice($order, 4)])
        ->assertNoJavaScriptErrors();
});

it('opens the column menu from a header click and never sorts', function (): void {
    $page = companiesTable($this->user, $this->workspace->slug);

    openMenuOf($page, 'created_at')
        ->assertScript(visibleMenuItems(), ['Sort ascending', 'Sort descending', 'Move left', 'Move right', 'Pin to left', 'Edit column label', 'Hide from view'])
        ->wait(0.5)
        ->assertAttribute(columnHeader('created_at'), 'aria-sort', 'none')
        ->assertVisible(byRole('button', 'Sort'))
        ->assertNoJavaScriptErrors();

    expect(savedTable($this->user))->toBeNull();
});

it('sorts a column both ways from its menu and shows the sort in the bar', function (): void {
    $page = companiesTable($this->user, $this->workspace->slug);

    openMenuOf($page, 'creator.name')
        ->click(columnMenuItem('sortAscending'))
        ->assertAttribute(columnHeader('creator.name'), 'aria-sort', 'ascending')
        ->assertVisible(byRole('button', 'Sorted by Created By, ascending'));
    waitUntil($page, '('.focusedColumn().') === "creator.name"');

    openMenuOf($page, 'creator.name')
        ->assertScript(checkedSort(), ['Sort ascending'])
        ->click(columnMenuItem('sortDescending'))
        ->assertVisible(byRole('button', 'Sorted by Created By, descending'));

    $page->assertQueryStringHas('sort', 'creator.name:desc')
        ->refresh()
        ->assertAttribute(columnHeader('creator.name'), 'aria-sort', 'descending');

    openMenuOf($page, 'creator.name')->assertScript(checkedSort(), ['Sort descending']);
    closeColumnMenu($page);
    openMenuOf($page, 'created_at')
        ->assertScript(checkedSort(), [])
        ->assertNoJavaScriptErrors();
});

it('changes a sorted column in place and puts a new one first, keeping the other sorts', function (): void {
    rememberCompaniesTable($this->user, ['sort' => 'name:asc,created_at:desc']);
    $page = companiesTable($this->user, $this->workspace->slug)
        ->assertVisible(byRole('button', 'Sorted by Company, ascending, then 1 more'));

    openMenuOf($page, 'created_at')
        ->assertScript(checkedSort(), ['Sort descending'])
        ->click(columnMenuItem('sortAscending'));
    waitForDatabase($page, fn (): bool => savedTable($this->user)?->sort === 'name:asc,created_at:asc');

    expect(savedTable($this->user)?->sort)->toBe('name:asc,created_at:asc');

    openMenuOf($page, 'creator.name')
        ->assertScript(checkedSort(), [])
        ->click(columnMenuItem('sortDescending'))
        ->assertVisible(byRole('button', 'Sorted by Created By, descending, then 2 more'))
        ->assertNoJavaScriptErrors();
    waitForDatabase($page, fn (): bool => savedTable($this->user)?->sort === 'creator.name:desc,name:asc,created_at:asc');

    expect(savedTable($this->user)?->sort)->toBe('creator.name:desc,name:asc,created_at:asc');
});

it('opens the menu of every header from a click on its cell, and offers no sort on a column that cannot sort', function (): void {
    $page = companiesTable($this->user, $this->workspace->slug);
    $sortable = [];

    foreach ($page->script(headerOrder()) as $column) {
        $page->page()->locator(columnHeader($column))->click(['position' => ['x' => 150, 'y' => 6]]);
        waitUntil($page, menuItemFocused())->assertAttribute(columnTrigger($column), 'aria-expanded', 'true');
        $sortable[$column] = in_array('Sort ascending', $page->script(visibleMenuItems()), true);
        closeColumnMenu($page);
    }

    expect($sortable)->toMatchArray(['name' => true, 'created_at' => true, 'custom_attributes.domains' => false]);
    $page->assertNoJavaScriptErrors();
});

it('opens the menu from Enter or Space on a focused header and returns focus on Escape', function (): void {
    $page = companiesTable($this->user, $this->workspace->slug)
        ->assertAttribute(columnTrigger('created_at'), 'aria-haspopup', 'menu');

    foreach (['Enter', 'Space'] as $key) {
        $page->assertAttribute(columnTrigger('created_at'), 'aria-expanded', 'false')
            ->keys(columnTrigger('created_at'), $key);
        waitUntil($page, menuItemFocused())->assertAttribute(columnTrigger('created_at'), 'aria-expanded', 'true');
        closeColumnMenu($page)->assertFocused(columnTrigger('created_at'));
    }

    $page->assertAttribute(columnHeader('created_at'), 'aria-sort', 'none')
        ->assertNoJavaScriptErrors();
});

it('focuses the first item of the menu that Enter or Space opens', function (): void {
    $page = companiesTable($this->user, $this->workspace->slug);
    $page->keys(columnTrigger('created_at'), 'Enter');

    waitUntil($page, menuItemFocused());
    waitUntil($page, focusedMenuItem().' === "Sort ascending"')->assertNoJavaScriptErrors();
});

it('places the column menu below its header cell on the start edge', function (): void {
    $page = companiesTable($this->user, $this->workspace->slug);

    openMenuOf($page, 'created_at')->wait(0.3);
    $menu = boxOf($page, byRole('menu', 'Column options'));
    $header = boxOf($page, columnHeader('created_at'));

    expect(abs($menu['x'] - $header['x']))->toBeLessThanOrEqual(1.0)
        ->and(abs($menu['y'] - $header['y'] - $header['height'] - 4))->toBeLessThanOrEqual(1.0);
    $page->assertNoJavaScriptErrors();
});

it('stays on the list when a column menu item is double-clicked', function (): void {
    $page = companiesTable($this->user, $this->workspace->slug);

    openMenuOf($page, 'created_at')->page()->locator(columnMenuItem('pin'))->dblclick();

    $page->assertPresent(columnHeader('created_at').'[data-pinned]')
        ->wait(0.5)
        ->assertPathIs("/app/{$this->workspace->slug}/companies")
        ->assertMissing('[role=dialog]')
        ->assertNoJavaScriptErrors();
});

it('disables the moves at the edges', function (): void {
    $page = companiesTable($this->user, $this->workspace->slug);
    $order = $page->script(headerOrder());

    openMenuOf($page, $order[0])
        ->assertAttribute(columnMenuItem('moveLeft'), 'aria-disabled', 'true')
        ->assertAttributeMissing(columnMenuItem('moveRight'), 'aria-disabled');
    closeColumnMenu($page);

    openMenuOf($page, end($order))
        ->assertAttribute(columnMenuItem('moveRight'), 'aria-disabled', 'true')
        ->assertAttributeMissing(columnMenuItem('moveLeft'), 'aria-disabled')
        ->assertNoJavaScriptErrors();
});

it('closes the menu when focus leaves it', function (): void {
    $page = companiesTable($this->user, $this->workspace->slug);

    foreach (['Tab', 'Shift+Tab'] as $key) {
        openMenuOf($page, 'created_at')->keys(':focus', $key);
        waitUntil($page, visibleMenuItems().'.length === 0')
            ->assertAttribute(columnTrigger('created_at'), 'aria-expanded', 'false');
    }

    $page->assertFocused(columnTrigger('created_at'))
        ->assertNoJavaScriptErrors();
});

it('moves the focus on to another control when Tab closes the menu', function (): void {
    $page = companiesTable($this->user, $this->workspace->slug)->keys(columnTrigger('created_at'), 'Enter');

    waitUntil($page, menuItemFocused())->keys(':focus', 'Tab');
    waitUntil($page, visibleMenuItems().'.length === 0')
        ->wait(0.3)
        ->assertScript('document.activeElement !== document.body && document.activeElement.checkVisibility()', true)
        ->assertNoJavaScriptErrors();
});

it('jumps to the first and last menu item with Home and End', function (): void {
    $page = companiesTable($this->user, $this->workspace->slug);

    openMenuOf($page, 'created_at')->keys(':focus', 'End')
        ->assertScript(focusedMenuItem(), 'Hide from view')
        ->keys(':focus', 'Home')
        ->assertScript(focusedMenuItem(), 'Sort ascending')
        ->assertNoJavaScriptErrors();
});

it('moves a column right past a hidden one', function (): void {
    hideListColumns($this->user, $this->workspace, CrmEntity::Company, 'creator.name');
    $page = companiesTable($this->user, $this->workspace->slug);
    $order = $page->script(headerOrder());
    $index = array_search('accountOwner.name', $order, true);

    openMenuOf($page, 'accountOwner.name')
        ->click(columnMenuItem('moveRight'))
        ->assertScript(headerOrder().'.indexOf("accountOwner.name")', $index + 1)
        ->assertScript(headerOrder().'['.$index.']', $order[$index + 1])
        ->assertNoJavaScriptErrors();
});

it('works the handle by keyboard alone and keeps focus on the moved column', function (): void {
    $page = companiesTable($this->user, $this->workspace->slug);
    $index = array_search('creator.name', $page->script(headerOrder()), true);
    $trigger = columnTrigger('creator.name');

    $page->keys($trigger, 'Enter');
    stepToMenuItem(waitUntil($page, menuItemFocused()), 'Move right')
        ->keys(':focus', 'Enter')
        ->assertScript(headerOrder().'.indexOf("creator.name")', $index + 1)
        ->assertFocused($trigger)
        ->keys($trigger, 'ArrowLeft')
        ->assertScript(headerOrder().'.indexOf("creator.name")', $index)
        ->assertFocused($trigger)
        ->keys($trigger, 'Enter');
    waitUntil($page, menuItemFocused());
    closeColumnMenu($page)
        ->assertFocused($trigger)
        ->assertNoJavaScriptErrors();
});

it('opens the menu on a plain header click but not after a drag that comes back to the header', function (): void {
    $page = companiesTable($this->user, $this->workspace->slug);

    expect($page->script(pressHeader('created_at', '[data-column-menu-trigger]', 2)))->toBeFalse();
    waitUntil($page, menuItemFocused());
    closeColumnMenu($page);

    expect($page->script(pressHeader('created_at', '[data-column-menu-trigger]', 40)))->toBeTrue();
    $page->wait(0.5)
        ->assertScript(visibleMenuItems(), [])
        ->assertAttribute(columnTrigger('created_at'), 'aria-expanded', 'false')
        ->assertNoJavaScriptErrors();
});

it('reorders a column dragged from its header and leaves the sort alone', function (): void {
    $page = companiesTable($this->user, $this->workspace->slug)
        ->drag(columnTrigger('creator.name'), columnHeader('created_at'))
        ->assertScript(headerOrder().'.slice(0, 4)', ['name', 'accountOwner.name', 'created_at', 'creator.name'])
        ->assertScript(visibleMenuItems(), [])
        ->assertAttribute(columnHeader('creator.name'), 'aria-sort', 'none')
        ->assertVisible(byRole('button', 'Sort'))
        ->assertNoJavaScriptErrors();
    waitForDatabase($page, fn (): bool => savedTable($this->user) !== null);

    expect(savedTable($this->user)?->sort)->toBeNull();
});

it('starts no drag from the resize grip or from a touch', function (): void {
    $page = companiesTable($this->user, $this->workspace->slug);
    $order = $page->script(headerOrder());

    expect($page->script(pressHeader('created_at', '[data-column-resize]', 40)))->toBeFalse()
        ->and($page->script(pressHeader('created_at', '[data-column-menu-trigger]', 40, 'touch')))->toBeFalse();

    $page->wait(0.3)
        ->assertScript(headerOrder(), $order)
        ->assertNoJavaScriptErrors();
});

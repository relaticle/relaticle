<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\User;
use App\Support\ColumnWidth;
use App\Web\Records\Controllers\RecordTableController;
use Pest\Browser\Api\AwaitableWebpage;

mutates(RecordTableController::class);

beforeEach(function (): void {
    $this->withVite();

    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->ownedWorkspaces()->first();
    Company::factory()->recycle([$this->user, $this->workspace])->count(3)->create();
});

it('renames a column from its handle menu and keeps the name after a reload', function (): void {
    $page = companiesTable($this->user, $this->workspace->slug);

    openMenuOf($page, 'created_at')
        ->click(columnMenuItem('editLabel'))
        ->type(inRole('dialog', 'Edit column label', 'internal:role=textbox'), 'Added on')
        ->click(inRole('dialog', 'Edit column label', byRole('button', 'Save')))
        ->assertSeeIn(columnHeader('created_at'), 'Added on');
    waitForDatabase($page, fn (): bool => savedTable($this->user)?->labels === ['created_at' => 'Added on']);

    $page->refresh()
        ->assertSeeIn(columnHeader('created_at'), 'Added on')
        ->assertNoJavaScriptErrors();
});

it('shows the move cursor on a movable header and keeps the pointer on its controls', function (): void {
    $page = companiesTable($this->user, $this->workspace->slug);
    $cursor = fn (string $selector): string => sprintf('getComputedStyle(document.querySelector(`%s`)).cursor', $selector);

    $page->assertScript($cursor(columnHeader('created_at')), 'move')
        ->assertScript($cursor(columnHeader('name')), 'move')
        ->assertScript($cursor(columnTrigger('created_at')), 'pointer')
        ->assertScript($cursor(columnHeader('created_at').' [data-column-resize]'), 'col-resize')
        ->assertNoJavaScriptErrors();
});

it('lines up the select-all checkbox with the row checkboxes', function (): void {
    $page = companiesTable($this->user, $this->workspace->slug);

    expect(boxOf($page, 'thead [role=checkbox]')['x'])->toBe(boxOf($page, 'tbody tr:first-child [role=checkbox]')['x']);
    $page->assertNoJavaScriptErrors();
});

it('keeps the menu of the first column inside the table, clear of the sidebar', function (): void {
    rememberCompaniesTable($this->user, ['widths' => ['name' => ColumnWidth::MIN]]);
    $page = companiesTable($this->user, $this->workspace->slug);

    openMenuOf($page, 'name')->wait(0.3);

    expect(boxOf($page, byRole('menu', 'Column options'))['x'])->toBeGreaterThanOrEqual(boxOf($page, '[data-table-box]')['x']);
    $page->assertNoJavaScriptErrors();
});

it('keeps the column menu on screen when its column sits near an edge of the window', function (): void {
    rememberCompaniesTable($this->user, ['widths' => ['name' => ColumnWidth::MIN, 'accountOwner.name' => ColumnWidth::MIN]]);
    $page = companiesTable($this->user, $this->workspace->slug)->resize(800, 900)->wait(0.5);

    foreach (['accountOwner.name', 'updated_at'] as $column) {
        openMenuOf($page, $column)->wait(0.3);
        $menu = boxOf($page, byRole('menu', 'Column options'));

        expect($menu['x'])->toBeGreaterThanOrEqual(8.0)
            ->and($menu['x'] + $menu['width'])->toBeLessThanOrEqual(792.0);
        closeColumnMenu($page);
    }

    $page->assertNoJavaScriptErrors();
});

it('starts every header control collapsed and named after its column, and hides the resize handles from assistive tech', function (): void {
    $controls = '[...document.querySelectorAll("th[data-column] [data-column-menu-trigger]")]';
    $handles = '[...document.querySelectorAll("th[data-column] [data-column-resize]")]';
    $page = companiesTable($this->user, $this->workspace->slug);
    $columns = count($page->script(headerOrder()));

    $page->assertScript("{$controls}.filter((control) => control.getAttribute('role') === 'button' && control.getAttribute('aria-expanded') === 'false' && control.getAttribute('aria-haspopup') === 'menu' && !control.hasAttribute('aria-label')).length", $columns)
        ->assertScript("new Set({$controls}.map((control) => control.textContent.trim())).size", $columns)
        ->assertVisible(inRole('columnheader', 'Company', byRole('button', 'Company')))
        ->assertScript("{$handles}.filter((handle) => handle.getAttribute('aria-hidden') === 'true' && handle.tabIndex === -1).length", $columns)
        ->assertNoJavaScriptErrors();
});

it('opens the column menu above its button when only the space above fits it', function (): void {
    $page = companiesTable($this->user, $this->workspace->slug)->resize(1280, 600)->wait(0.5);
    $page->script('document.querySelector("[data-table-box]").style.marginTop = "300px"');

    openMenuOf($page, 'created_at')->wait(0.3);
    $menu = boxOf($page, byRole('menu', 'Column options'));

    expect($menu['y'])->toBeGreaterThanOrEqual(0.0)
        ->and($menu['y'] + $menu['height'])->toBeLessThanOrEqual(boxOf($page, columnTrigger('created_at'))['y']);
    $page->assertNoJavaScriptErrors();
});

it('keeps the column menu inside a viewport too short for either side of its button', function (): void {
    $page = companiesTable($this->user, $this->workspace->slug)->resize(1280, 340)->wait(0.5);

    openMenuOf($page, 'created_at')->wait(0.3);
    $menu = boxOf($page, byRole('menu', 'Column options'));

    expect($menu['y'])->toBeGreaterThanOrEqual(0.0)
        ->and($menu['y'] + $menu['height'])->toBeLessThanOrEqual(340.0);

    $page->keys(':focus', 'End')
        ->assertScript('(() => { const item = document.activeElement.getBoundingClientRect(); return item.top >= 0 && item.bottom <= innerHeight; })()', true)
        ->assertNoJavaScriptErrors();
});

it('outlines the header control when the keyboard focuses it', function (): void {
    $ring = sprintf('getComputedStyle(document.querySelector(`%s`)).boxShadow', columnTrigger('created_at'));
    $page = companiesTable($this->user, $this->workspace->slug);
    $plain = $page->script($ring);

    $page->keys(columnTrigger('creator.name'), 'Tab')
        ->assertFocused(columnTrigger('created_at'))
        ->assertScript('document.activeElement.matches(":focus-visible")', true);

    expect($page->script($ring))->not->toBe($plain)->toMatch('/[1-9]\d*px/');
    $page->assertNoJavaScriptErrors();
});

it('closes an open filter popover when a column header is clicked, on its name or beside it', function (): void {
    $page = companiesTable($this->user, $this->workspace->slug);
    $header = $page->page()->locator(columnHeader('created_at'));

    foreach ([['x' => 50, 'y' => 20], ['x' => 150, 'y' => 6]] as $spot) {
        $page->click(byRole('button', 'Add filter'))->assertVisible(byRole('listbox', 'Add filter'));
        $header->click(['position' => $spot]);

        waitUntil($page, menuItemFocused())->assertMissing(byRole('listbox', 'Add filter'));
        closeColumnMenu($page);
    }

    $page->assertNoJavaScriptErrors();
});

it('closes the column menu when the table scrolls its header away', function (): void {
    $page = companiesTable($this->user, $this->workspace->slug)->resize(1100, 700);

    openMenuOf($page, 'accountOwner.name')->script('document.querySelector("[data-table-box]").scrollLeft = 400');

    waitUntil($page, visibleMenuItems().'.length === 0')->assertNoJavaScriptErrors();
});

it('switches the menu to the header clicked next', function (): void {
    $page = companiesTable($this->user, $this->workspace->slug);

    openMenuOf($page, 'created_at')
        ->click(columnTrigger('name'))
        ->assertAttribute(columnTrigger('name'), 'aria-expanded', 'true')
        ->assertAttribute(columnTrigger('created_at'), 'aria-expanded', 'false')
        ->wait(0.3)
        ->assertCount(byRole('menu', 'Column options'), 1)
        ->assertAttribute(columnMenuItem('moveLeft'), 'aria-disabled', 'true')
        ->assertNoJavaScriptErrors();
});

it('closes the menu when another header starts a drag', function (): void {
    $page = companiesTable($this->user, $this->workspace->slug);

    expect(openMenuOf($page, 'created_at')->script(pressHeader('creator.name', '[data-column-menu-trigger]', 40)))->toBeTrue();

    waitUntil($page, visibleMenuItems().'.length === 0')->assertNoJavaScriptErrors();
});

it('does not open the menu after a resize that ends on the header at the minimum width', function (): void {
    rememberCompaniesTable($this->user, ['widths' => ['created_at' => ColumnWidth::MIN]]);

    companiesTable($this->user, $this->workspace->slug)
        ->drag(columnHeader('created_at').' [data-column-resize]', columnTrigger('created_at'))
        ->wait(0.5)
        ->assertScript(visibleMenuItems(), [])
        ->assertAttribute(columnTrigger('created_at'), 'aria-expanded', 'false')
        ->assertNoJavaScriptErrors();
});

function readTableAgain(AwaitableWebpage $page): void
{
    $page->script('window.dispatchEvent(new CustomEvent("ai-write-completed"))');
}

it('opens the menu from a header click while the table is loading', function (): void {
    $page = companiesTable($this->user, $this->workspace->slug);
    $page->script(slowRequest('GET', '/companies', answerAfter: 3000));
    readTableAgain($page);

    openMenuOf($page->assertPresent('[aria-busy=true]'), 'created_at')
        ->assertPresent('[aria-busy=true]')
        ->assertNotPresent('[aria-busy=true]')
        ->assertVisible(columnMenuItem('moveRight'))
        ->assertNoJavaScriptErrors();
});

it('moves a column by the neighbours it has when the item is chosen, not when the menu opened', function (): void {
    $page = companiesTable($this->user, $this->workspace->slug);
    $order = $page->script(headerOrder());
    $index = array_search('creator.name', $order, true);

    openMenuOf($page, 'creator.name');
    rememberCompaniesTable($this->user, ['columns' => array_map(
        fn (string $name): array => ['type' => 'column', 'name' => $name, 'isToggled' => $name !== $order[$index + 1]],
        $order,
    )]);
    readTableAgain($page);

    $page->assertMissing(columnHeader($order[$index + 1]))
        ->click(columnMenuItem('moveRight'))
        ->assertScript(headerOrder().'.slice('.$index.', '.($index + 2).')', [$order[$index + 2], 'creator.name'])
        ->assertNoJavaScriptErrors();
});

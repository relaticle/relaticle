<?php

declare(strict_types=1);

use App\Enums\CrmEntity;
use App\Models\SavedView;
use App\Models\TablePreference;
use App\Web\Records\Controllers\RecordTableViewController;

mutates(RecordTableViewController::class);

beforeEach(function (): void {
    $this->travelTo('2026-11-13 10:00:00');
    $this->owner = companiesOwner();
    $this->workspace = $this->owner->currentWorkspace;
    $this->names = ['Acme Robotics', 'Globex', 'Initech'];
    seedCompanies($this->owner, $this->names);
    $this->order = fn (): ?array => TablePreference::query()->withoutGlobalScopes()->whereBelongsTo($this->owner)->where('entity', CrmEntity::Company)->value('view_order');
});

function viewRow(string $name): string
{
    return "[...document.querySelectorAll('[role=menu][aria-label=\"Views\"] [data-drag-key]')].find((row) => row.innerText.trim() === ".json_encode($name).')';
}

function viewRowNames(): string
{
    return '[...document.querySelectorAll(`[role=menu][aria-label="Views"] [data-drag-key]`)].filter((row) => row.checkVisibility()).map((row) => row.innerText.trim())';
}

it('opens a view from the sheet of a phone and shows no discard or save control after a change', function (): void {
    companiesView($this->owner, 'Hot leads', ['sort' => 'name:desc']);

    $page = openOn($this->owner, $this->workspace, 'companies', 390, 844)
        ->click(byRole('button', 'All companies, switch view'))
        ->assertVisible(byPlaceholder('Search views…'))
        ->assertScript(viewRowNames(), ['All companies', 'Hot leads'])
        ->wait(0.3)
        ->assertScript('(() => { const box = document.querySelector(`[role=menu][aria-label="Views"]`).closest("[data-react-sheet]").getBoundingClientRect(); return [Math.round(box.left), Math.round(box.right), Math.round(box.bottom)]; })()', [0, 390, 844])
        ->click(byRole('menuitem', 'Hot leads'))
        ->assertVisible(byRole('button', 'Hot leads, switch view'));

    openPhoneTool($page, 'filter')
        ->click(inRole('listbox', 'Add filter', byRole('option', 'Company')))
        ->click(inRole('listbox', 'Conditions for Company', byRole('option', 'contains')))
        ->type(byPlaceholder('Type a value'), 'glo')
        ->click(byRole('button', 'Show results'))
        ->assertVisible(byRole('button', 'Remove filter: Company contains glo'))
        ->assertVisible(byRole('button', 'Hot leads, switch view'))
        ->assertMissing(byRole('button', 'Save'))
        ->assertMissing(byRole('button', 'Discard changes'))
        ->assertNoJavaScriptErrors();
});

it('keeps a tabbed-to chip control inside the strip and clear of its faded edges on a phone', function (): void {
    $chip = 'Company contains chip2';
    $inside = '(() => { const strip = document.querySelector(`'.FILTER_STRIP.'`); const bounds = strip.getBoundingClientRect(); const box = document.activeElement.getBoundingClientRect(); const faded = (side) => strip.parentElement.hasAttribute(`data-fade-${side}`) ? 31 : 0; return strip.contains(document.activeElement) && box.left >= bounds.left + faded("start") && box.right <= bounds.right - faded("end"); })()';

    $page = openOn($this->owner, $this->workspace, 'companies'.nameRules(3), 390, 844)
        ->assertPresent(byRole('group', $chip));
    $page->script('document.querySelector(`'.FILTER_STRIP.'`).scrollLeft = 0');

    $page->keys(byRole('button', 'Remove filter: Company contains chip1'), 'Tab')
        ->assertScript(focusedName(), $chip)
        ->assertScript($inside, true)
        ->keys(byRole('button', $chip), 'Tab')
        ->assertScript(focusedName(), "Remove filter: {$chip}")
        ->assertScript($inside, true)
        ->assertNoJavaScriptErrors();
});

it('reopens the switcher with an empty search and the remaining views after deleting a found view', function (): void {
    foreach (['Hot leads', 'Cold leads', 'Renewals'] as $name) {
        companiesView($this->owner, $name);
    }

    openCompaniesList($this->owner)
        ->click(byRole('button', 'All companies, switch view'))
        ->type(byPlaceholder('Search views…'), 'hot')
        ->assertScript(viewRowNames(), ['Hot leads'])
        ->hover(byRole('menuitem', 'Hot leads'))
        ->click(viewActions('Hot leads'))
        ->click(byRole('menuitem', 'Delete view'))
        ->assertVisible(byRole('heading', 'Delete "Hot leads"?'))
        ->click(byRole('button', 'Delete'))
        ->assertMissing(byRole('heading', 'Delete "Hot leads"?'))
        ->click(byRole('button', 'All companies, switch view'))
        ->assertValue(byPlaceholder('Search views…'), '')
        ->assertScript(viewRowNames().'.sort()', ['All companies', 'Cold leads', 'Renewals'])
        ->assertNoJavaScriptErrors();
});

it('cancels a view confirmation on a phone, where the switcher is a sheet', function (): void {
    $view = companiesView($this->owner, 'Hot leads');

    openOn($this->owner, $this->workspace, 'companies', 390, 844)
        ->click(byRole('button', 'All companies, switch view'))
        ->click(viewActions('Hot leads'))
        ->click(byRole('menuitem', 'Delete view'))
        ->assertVisible(byRole('heading', 'Delete "Hot leads"?'))
        ->click(byRole('button', 'Cancel'))
        ->assertMissing(byRole('heading', 'Delete "Hot leads"?'))
        ->assertVisible(byRole('button', 'All companies, switch view'))
        ->assertNoJavaScriptErrors();

    expect(SavedView::query()->withoutGlobalScopes()->whereKey($view->getKey())->exists())->toBeTrue();
});

it('works the switcher with the keyboard and keeps the focus on the row it moves', function (): void {
    $alpha = companiesView($this->owner, 'Alpha');
    $beta = companiesView($this->owner, 'Beta');
    $trigger = byRole('button', 'All companies, switch view');

    $page = openCompaniesList($this->owner)
        ->keys($trigger, 'Enter')
        ->assertScript(focusedName(), 'Search views…')
        ->keys(byPlaceholder('Search views…'), 'Escape')
        ->assertMissing(byPlaceholder('Search views…'))
        ->assertScript(focusedName(), 'All companies, switch view')
        ->keys($trigger, 'Enter')
        ->assertScript(viewRowNames(), ['All companies', 'Alpha', 'Beta'])
        ->keys(viewActions('Beta'), 'Enter')
        ->assertScript(focusedName(), 'Move up')
        ->keys(byRole('menuitem', 'Move up'), 'Enter')
        ->assertScript(viewRowNames(), ['All companies', 'Beta', 'Alpha']);

    waitForDatabase($page, fn (): bool => ($this->order)() === ['list', $beta->getKey(), $alpha->getKey()]);
    expect(($this->order)())->toBe(['list', $beta->getKey(), $alpha->getKey()]);

    $page->assertVisible(byPlaceholder('Search views…'))
        ->assertScript(focusedName(), 'Actions for Beta')
        ->assertNoJavaScriptErrors();
});

it('keeps a long view name truncated, opens its row menu inside the viewport and gives the trigger the full name', function (): void {
    $name = 'Quarterly enterprise renewals across every region with a signed order form and a named champion';
    companiesView($this->owner, $name);
    $right = fn (array $box): float => $box['x'] + $box['width'];

    $page = openCompaniesList($this->owner)
        ->click(byRole('button', 'All companies, switch view'))
        ->assertScript('(() => { const label = '.viewRow($name).'.querySelector("[title]"); return [label.title, label.scrollWidth > label.clientWidth]; })()', [$name, true])
        ->hover(byRole('menuitem', $name))
        ->click(viewActions($name))
        ->assertVisible(byRole('menuitem', 'Rename'))
        ->wait(0.3);

    $menu = boxOf($page, 'internal:role=menu >> internal:has='.json_encode(byRole('menuitem', 'Rename')).' >> nth=-1');
    $views = boxOf($page, byRole('menu', 'Views'));
    $kebab = boxOf($page, viewActions($name));

    expect($menu['x'])->toBeGreaterThanOrEqual($right($views))
        ->and($right($menu))->toBeLessThanOrEqual(1440.0)
        ->and($menu['y'])->toBeGreaterThanOrEqual(0.0)
        ->and($menu['y'] + $menu['height'])->toBeLessThanOrEqual(900.0)
        ->and($right($kebab))->toBeLessThanOrEqual($right($views));

    $page->click(viewActions($name))
        ->click(byRole('menuitem', $name))
        ->assertAttribute(byRole('button', "{$name}, switch view"), 'title', $name)
        ->resize(390, 844)
        ->click(byRole('button', "{$name}, switch view"))
        ->assertVisible(viewActions($name))
        ->wait(0.3);

    $kebab = boxOf($page, viewActions($name));

    expect($kebab['x'])->toBeGreaterThanOrEqual(0.0)
        ->and($right($kebab))->toBeLessThanOrEqual(390.0);
    $page->assertNoJavaScriptErrors();
});

it('lists the pipeline first on opportunities and opens a saved view or the built-in list from the board', function (): void {
    SavedView::factory()->for($this->owner)->for($this->workspace)->create(['entity' => CrmEntity::Opportunity, 'name' => 'Open pipeline']);
    $list = "/app/{$this->workspace->slug}/opportunities";

    $page = visitAs($this->owner, $list, 1440, 900)
        ->assertPathIs("{$list}/board")
        ->click(byRole('button', 'Pipeline, switch view'))
        ->assertVisible(byPlaceholder('Search views…'))
        ->assertScript(viewRowNames(), ['Pipeline', 'All opportunities', 'Open pipeline'])
        ->assertScript('(() => { const [board, ...lists] = [...document.querySelectorAll(`[role=menu][aria-label="Views"] [data-drag-key]`)].map((row) => row.querySelector("svg").innerHTML); return lists.length === 2 && lists.every((tile) => tile === lists[0] && tile !== board); })()', true)
        ->click(byRole('menuitem', 'Open pipeline'))
        ->assertVisible(byRole('button', 'Open pipeline, switch view'))
        ->assertPathIs($list);

    $page->navigate("{$list}/board")
        ->click(byRole('button', 'Pipeline, switch view'))
        ->click(byRole('menuitem', 'All opportunities'))
        ->assertVisible(byRole('button', 'All opportunities, switch view'))
        ->assertPathIs($list)
        ->assertScript(queryValue('view'), 'all')
        ->refresh()
        ->assertVisible(byRole('button', 'All opportunities, switch view'))
        ->assertPathIs($list)
        ->assertNoJavaScriptErrors();
});

it('narrows the rows by name and takes no part in dragging while a query is typed', function (): void {
    foreach (['Alpha one', 'Alpha two', 'Beta'] as $name) {
        companiesView($this->owner, $name);
    }

    $page = openCompaniesList($this->owner)
        ->click(byRole('button', 'All companies, switch view'))
        ->assertScript(viewRowNames(), ['All companies', 'Alpha one', 'Alpha two', 'Beta'])
        ->type(byPlaceholder('Search views…'), 'alpha')
        ->assertScript(viewRowNames(), ['Alpha one', 'Alpha two'])
        ->drag(byRole('menuitem', 'Alpha two'), byRole('menuitem', 'Alpha one'))
        ->wait(1);

    expect(($this->order)())->toBeNull();

    $page->navigate("/app/{$this->workspace->slug}/companies?view=all")
        ->click(byRole('button', 'All companies, switch view'))
        ->assertScript(viewRowNames(), ['All companies', 'Alpha one', 'Alpha two', 'Beta'])
        ->assertNoJavaScriptErrors();
});

it('keeps a row in its hover look while its menu is open', function (): void {
    foreach (['Alpha', 'Beta'] as $name) {
        companiesView($this->owner, $name);
    }

    $look = fn (string $name): string => '(() => { const row = '.viewRow($name).'; return [getComputedStyle(row).backgroundColor, getComputedStyle(row.querySelector("[data-view-actions]")).color]; })()';

    $page = openCompaniesList($this->owner)
        ->click(byRole('button', 'All companies, switch view'))
        ->hover(byPlaceholder('Search views…'))
        ->wait(0.3);
    $rest = $page->script($look('Beta'));

    $page->hover(byRole('menuitem', 'Beta'))->wait(0.3);
    $hover = $page->script($look('Beta'));

    expect($hover[0])->not->toBe($rest[0])
        ->and($hover[1])->not->toBe($rest[1]);

    $page->hover(byRole('menuitem', 'Alpha'))
        ->click(viewActions('Alpha'))
        ->assertVisible(byRole('menuitem', 'Rename'))
        ->hover(byPlaceholder('Search views…'))
        ->assertScript($look('Alpha'), $hover)
        ->assertScript($look('Beta'), $rest)
        ->assertNoJavaScriptErrors();
});

<?php

declare(strict_types=1);

use App\Enums\CrmEntity;
use App\Models\Company;
use App\Models\TablePreference;
use App\Web\Records\Controllers\RecordTableController;
use Pest\Browser\Api\AwaitableWebpage;

mutates(RecordTableController::class);

beforeEach(function (): void {
    $this->travelTo('2026-11-13 10:00:00');
    $this->owner = companiesOwner();
    $this->workspace = $this->owner->currentWorkspace;
    $this->names = ['Acme Robotics', 'Globex', 'Initech'];
    $this->companies = seedCompanies($this->owner, $this->names);
    $this->stored = fn (string $key, CrmEntity $entity = CrmEntity::Company): mixed => TablePreference::query()->withoutGlobalScopes()->whereBelongsTo($this->owner)->where('entity', $entity)->first()?->state->{$key};
});

function pickSort(AwaitableWebpage $page, string $label): AwaitableWebpage
{
    return $page->click(inRole('listbox', 'Sort by', byRole('option', $label)));
}

function sortRows(): string
{
    return '[...document.querySelectorAll("[data-sort-row]")].map((row) => row.dataset.sortRow)';
}

function sortGrip(string $label): string
{
    return byRole('button', "Move {$label}. Use the up and down arrows.");
}

function sortedAs(string $column): string
{
    return "document.querySelector('th[data-column=\"{$column}\"]').getAttribute('aria-sort')";
}

/** @return array<int, string> */
function iconPaths(string $icon): array
{
    preg_match_all('/ d="([^"]+)"/', svg($icon)->toHtml(), $paths);

    return $paths[1];
}

function shownIcon(string $button): string
{
    return "(() => { const button = [...document.querySelectorAll(`[role=group][aria-label=\"Filters\"] button`)].find((candidate) => (candidate.getAttribute('aria-label') ?? candidate.innerText.trim()) === ".json_encode($button)."); return [...button.querySelectorAll('svg')].filter((icon) => icon.checkVisibility()).map((icon) => [...icon.querySelectorAll('path')].map((path) => path.getAttribute('d'))); })()";
}

/** @param  array<int, string>  $names */
function pickCompanies(AwaitableWebpage $page, array $names): AwaitableWebpage
{
    addCompaniesChip($page, 'Company', 'is any of');

    foreach ($names as $name) {
        $page->click('internal:role=listbox[name=/^Value for Company is any of/] >> '.byRole('option', $name));
    }

    return $page->keys(byPlaceholder('Search options…'), 'Escape')
        ->assertMissing(byPlaceholder('Search options…'));
}

it('sets the sort from the control and shows it in the column header, then flips and clears it', function (): void {
    $dialog = byRole('dialog', 'Sort by');

    $page = openCompaniesList($this->owner)
        ->click(byRole('button', 'Sort'))
        ->assertVisible($dialog);

    pickSort($page, 'Company')
        ->assertScript(sortedAs('name'), 'ascending')
        ->assertVisible(byRole('button', 'Sorted by Company, ascending'))
        ->assertVisible($dialog)
        ->assertScript(focusedName(), 'Sort by Company. Pick another field')
        ->click(byRole('button', 'Company, ascending. Switch direction'))
        ->assertScript(sortedAs('name'), 'descending')
        ->assertVisible(byRole('button', 'Sorted by Company, descending'))
        ->assertVisible($dialog)
        ->click(byRole('button', 'Remove sort by Company'))
        ->assertScript(sortedAs('name'), 'none')
        ->assertVisible(byRole('button', 'Sort'))
        ->assertScript('(() => { const options = [...document.querySelectorAll(`[role=listbox][aria-label="Sort by"] [role=option]`)]; return options.length > 1 && options.every((option) => option.querySelector("svg path")?.getAttribute("d")); })()', true)
        ->assertNoJavaScriptErrors();
});

it('adds, searches, reorders and keeps several sorts', function (): void {
    $search = byPlaceholder('Sort by…');

    $page = openCompaniesList($this->owner)
        ->click(byRole('button', 'Sort'))
        ->assertScript(focusedName(), 'Sort by…')
        ->type($search, 'compa')
        ->assertScript(visibleNamesOf('option', 'Sort by'), ['Company'])
        ->keys($search, 'Enter')
        ->assertScript(sortRows(), ['name'])
        ->click(byRole('button', 'Add sort'))
        ->assertVisible(inRole('listbox', 'Sort by', byRole('option', 'Creation Date')))
        ->assertMissing(inRole('listbox', 'Sort by', byRole('option', 'Company')))
        ->keys($search, 'Escape')
        ->assertScript(sortRows(), ['name'])
        ->click(byRole('button', 'Add sort'));

    pickSort($page, 'Creation Date')
        ->assertScript(buttonText('Sorted by Company, ascending, then 1 more'), 'Sorted by Company +1')
        ->keys(sortGrip('Creation Date'), 'ArrowUp')
        ->assertScript(sortRows(), ['created_at', 'name'])
        ->assertScript(focusedName(), 'Move Creation Date. Use the up and down arrows.');

    waitForDatabase($page, fn (): bool => ($this->stored)('sort') === 'created_at:asc,name:asc');
    expect(($this->stored)('sort'))->toBe('created_at:asc,name:asc');

    $page->navigate("/app/{$this->workspace->slug}/companies")
        ->click(byRole('button', 'Sorted by Creation Date, ascending, then 1 more'))
        ->assertScript(sortRows(), ['created_at', 'name'])
        ->assertNoJavaScriptErrors();
});

it('keeps a sort moved by keyboard in place and focused when the previous sort write answers late', function (): void {
    $page = openCompaniesList($this->owner)
        ->click(byRole('button', 'Sort'));

    pickSort($page, 'Company')
        ->assertScript(sortedAs('name'), 'ascending');
    waitForDatabase($page, fn (): bool => ($this->stored)('sort') === 'name:asc');
    $page->assertScript('document.querySelector("table").closest("[aria-busy=true]") === null', true);

    $page->script(slowRequest('PUT', '/companies/table', answerAfter: 1000));
    $page->script('(() => { window.sortOrders = []; new MutationObserver(() => window.sortOrders.push([...document.querySelectorAll("[data-sort-row]")].map((row) => row.dataset.sortRow).join())).observe(document.body, { childList: true, subtree: true, attributes: true }); })()');

    $page->click(byRole('button', 'Add sort'));
    pickSort($page, 'Creation Date')
        ->assertScript(sortRows(), ['name', 'created_at'])
        ->keys(sortGrip('Creation Date'), 'ArrowUp')
        ->assertScript(sortRows(), ['created_at', 'name']);

    waitForDatabase($page, fn (): bool => ($this->stored)('sort') === 'created_at:asc,name:asc');

    $page->wait(1.2)
        ->assertScript('document.querySelector("table").closest("[aria-busy=true]") === null', true)
        ->assertScript(sortRows(), ['created_at', 'name'])
        ->assertScript('(() => { const moved = window.sortOrders.indexOf("created_at,name"); return moved > -1 && window.sortOrders.slice(moved).every((order) => order === "created_at,name"); })()', true)
        ->assertScript(focusedName(), 'Move Creation Date. Use the up and down arrows.')
        ->assertNoJavaScriptErrors();

    expect(($this->stored)('sort'))->toBe('created_at:asc,name:asc');
});

it('focuses the search every time the filter picker or the sort picker opens', function (): void {
    $page = openCompaniesList($this->owner)
        ->click(byRole('button', 'Add filter'))
        ->assertScript(focusedName(), 'Filter by…')
        ->click(inRole('listbox', 'Add filter', byRole('option', 'Company')))
        ->assertVisible(byRole('group', 'Company'))
        ->click(byRole('button', 'Add filter'))
        ->assertScript(focusedName(), 'Filter by…')
        ->keys(byPlaceholder('Filter by…'), 'Escape')
        ->assertMissing(byPlaceholder('Filter by…'))
        ->click(byRole('button', 'Add filter'))
        ->assertScript(focusedName(), 'Filter by…')
        ->click(byRole('button', 'Sort'));

    pickSort($page, 'Company')
        ->assertScript(sortRows(), ['name'])
        ->click(byRole('button', 'Add sort'))
        ->assertScript(focusedName(), 'Sort by…');

    pickSort($page, 'Creation Date')
        ->assertScript(sortRows(), ['name', 'created_at'])
        ->click(byRole('button', 'Add sort'))
        ->assertScript(focusedName(), 'Sort by…')
        ->keys(byPlaceholder('Sort by…'), 'Escape')
        ->click(byRole('button', 'Sort by Company. Pick another field'))
        ->assertScript(focusedName(), 'Sort by…')
        ->assertNoJavaScriptErrors();
});

it('drags sort rows into a new order and keeps the list and the rows in step', function (): void {
    rememberCompaniesTable($this->owner, ['sort' => 'name:asc,created_at:desc,updated_at:asc']);

    $page = openCompaniesList($this->owner)
        ->click(byRole('button', 'Sorted by Company, ascending, then 2 more'))
        ->assertScript(sortRows(), ['name', 'created_at', 'updated_at'])
        ->drag(sortGrip('Last Update'), sortGrip('Company'))
        ->assertScript(sortRows(), ['updated_at', 'name', 'created_at'])
        ->assertScript(sortedAs('updated_at'), 'ascending');

    waitForDatabase($page, fn (): bool => ($this->stored)('sort') === 'updated_at:asc,name:asc,created_at:desc');
    expect(($this->stored)('sort'))->toBe('updated_at:asc,name:asc,created_at:desc');

    $page->drag(sortGrip('Last Update'), byRole('button', 'Add sort'))
        ->assertScript(sortRows(), ['name', 'created_at', 'updated_at']);

    waitForDatabase($page, fn (): bool => ($this->stored)('sort') === 'name:asc,created_at:desc,updated_at:asc');
    expect(($this->stored)('sort'))->toBe('name:asc,created_at:desc,updated_at:asc');

    $page->assertScript(companiesShownIn($this->names, inOrder: true), $this->names)
        ->assertVisible(byRole('dialog', 'Sort by'))
        ->assertNoJavaScriptErrors();
});

it('reads Sort until a column is set and then Sorted by the column in two tones', function (): void {
    $page = openCompaniesList($this->owner)
        ->assertScript(buttonText('Sort'), 'Sort')
        ->click(byRole('button', 'Sort'));

    pickSort($page, 'Company')
        ->assertScript(buttonText('Sorted by Company, ascending'), 'Sorted by Company')
        ->assertScript('(() => { const colorOf = (text) => getComputedStyle([...document.querySelectorAll(`[aria-label="Sorted by Company, ascending"] span`)].find((part) => part.children.length === 0 && part.innerText.trim() === text)).color; return colorOf("Sorted by") !== colorOf("Company"); })()', true)
        ->assertNoJavaScriptErrors();
});

it('tells the sorted column and its direction in the tools of a phone', function (): void {
    rememberCompaniesTable($this->owner, ['sort' => 'name:desc']);

    openOn($this->owner, $this->workspace, 'companies', 390, 844)
        ->assertMissing(byRole('button', 'Sorted by Company, descending'))
        ->click(byRole('button', 'View and filter'))
        ->assertVisible(inRole('dialog', 'View and filter', byRole('button', 'Sort Company, descending')))
        ->assertNoJavaScriptErrors();
});

it('groups tasks from the group control, flips the direction with its arrow and clears the grouping', function (): void {
    companyTask($this->owner, $this->companies['Globex'], 'Send the contract');

    $page = openOn($this->owner, $this->workspace, 'tasks')
        ->assertScript(buttonText('Group'), 'Group')
        ->assertScript('document.querySelector("[data-filter-group] svg").checkVisibility()', true);
    $unset = $page->script(shownIcon('Group'));

    $page->click(byRole('button', 'Group'))
        ->click(inRole('menu', 'Group by', byRole('menuitemradio', 'Priority')))
        ->assertScript(buttonText('Grouped by Priority, ascending'), 'Priority')
        ->assertVisible(byRole('menu', 'Group by'))
        ->assertAttribute(inRole('menu', 'Group by', byRole('menuitemradio', 'Priority')), 'aria-checked', 'true')
        ->assertScript(shownIcon('Grouped by Priority, ascending'), [iconPaths('lucide-arrow-up-narrow-wide')]);

    waitForDatabase($page, fn (): bool => ($this->stored)('grouping', CrmEntity::Task) === 'priority_group:asc');
    expect(($this->stored)('grouping', CrmEntity::Task))->toBe('priority_group:asc')
        ->and($unset)->toHaveCount(1)->not->toBe([iconPaths('lucide-arrow-up-narrow-wide')]);

    $page->click(inRole('menu', 'Group by', byRole('menuitem', 'Descending')))
        ->assertScript(shownIcon('Grouped by Priority, descending'), [iconPaths('lucide-arrow-down-wide-narrow')])
        ->click(inRole('menu', 'Group by', byRole('menuitem', 'Clear grouping')))
        ->assertScript(buttonText('Group'), 'Group');

    waitForDatabase($page, fn (): bool => ($this->stored)('grouping', CrmEntity::Task) === null);
    expect(($this->stored)('grouping', CrmEntity::Task))->toBeNull();
    $page->assertNoJavaScriptErrors();
});

it('changes the field of an unfinished chip in place and opens its conditions', function (): void {
    addCompaniesChip(openCompaniesList($this->owner), 'Company', 'contains')
        ->click(chipPart('Company contains', 'field'))
        ->assertAttribute(chipPart('Company contains', 'field'), 'aria-expanded', 'true')
        ->click(inRole('listbox', 'Change field for Company contains', byRole('option', 'Creation source')))
        ->assertVisible(inRole('group', 'Creation source', byRole('button', 'Select condition')))
        ->assertScript(visibleNamesOf('group', 'Filters'), ['Creation source'])
        ->click(inRole('listbox', 'Conditions for Creation source', byRole('option', 'is any of')))
        ->assertVisible(byRole('listbox', 'Value for Creation source is any of'))
        ->assertNoJavaScriptErrors();
});

it('keeps the condition and the value of a chip when its own field is picked again', function (): void {
    openCompaniesList($this->owner, companiesFilterQuery(companiesRules([['field' => 'name', 'condition' => 'contains', 'value' => 'glo']])))
        ->click(chipPart('Company contains glo', 'field'))
        ->click(inRole('listbox', 'Change field for Company contains glo', byRole('option', 'Company')))
        ->assertMissing(byPlaceholder('Filter by…'))
        ->assertScript(visibleNamesOf('group', 'Filters'), ['Company contains glo'])
        ->assertScript(companiesShownIn($this->names), ['Globex'])
        ->assertNoJavaScriptErrors();
});

it('widens the list when a complete chip of a saved view changes field', function (): void {
    $view = companiesView($this->owner, 'Acme only', ['filters' => companiesRules([['field' => 'name', 'condition' => 'contains', 'value' => 'acme']])]);

    openCompaniesList($this->owner, "?view={$view->getKey()}")
        ->assertVisible(byRole('button', 'Acme only, switch view'))
        ->assertScript(companiesShownIn($this->names), ['Acme Robotics'])
        ->click(chipPart('Company contains acme', 'field'))
        ->click(inRole('listbox', 'Change field for Company contains acme', byRole('option', 'Creation source')))
        ->assertVisible(inRole('group', 'Creation source', byRole('button', 'Select condition')))
        ->assertScript(companiesShownIn($this->names), $this->names)
        ->assertMissing(byRole('button', 'Save'))
        ->assertMissing(byRole('button', 'Discard changes'))
        ->assertNoJavaScriptErrors();
});

it('opens the field list of a chip from the keyboard and marks the current field', function (): void {
    $field = chipPart('Company contains', 'field');
    $chosen = inRole('listbox', 'Change field for Company contains', byRole('option', 'Company'));

    addCompaniesChip(openCompaniesList($this->owner), 'Company', 'contains')
        ->keys(byPlaceholder('Type a value'), 'Escape')
        ->assertAttribute($field, 'aria-haspopup', 'listbox')
        ->assertAttribute($field, 'aria-label', 'Change field for Company contains')
        ->keys($field, 'Enter')
        ->assertAttribute($field, 'aria-expanded', 'true')
        ->assertScript(focusedName(), 'Filter by…')
        ->assertAttribute($chosen, 'aria-selected', 'true')
        ->assertScript('(() => { const options = [...document.querySelectorAll(`[role=listbox][aria-label="Change field for Company contains"] [role=option]`)]; return options.filter((option) => option.getAttribute("aria-selected") === "true").map((option) => [option.innerText.trim(), option.querySelectorAll("svg").length]); })()', [['Company', 2]])
        ->assertScript('(() => { const options = [...document.querySelectorAll(`[role=listbox][aria-label="Change field for Company contains"] [role=option]:not([aria-selected=true])`)]; return options.length > 1 && options.every((option) => option.querySelectorAll("svg").length === 1); })()', true)
        ->keys(byPlaceholder('Filter by…'), 'Escape')
        ->assertScript(focusedName(), 'Change field for Company contains')
        ->assertNoJavaScriptErrors();
});

it('shows the marks of the picked members and companies in the chips after a reload', function (): void {
    $page = openOn($this->owner, $this->workspace, 'people');

    pickCompanies($page, ['Acme Robotics']);
    addCompaniesChip($page, 'Created By', 'is any of')
        ->click(inRole('listbox', 'Value for Created By is any of', byRole('option', 'Avery Owner (me)')))
        ->assertVisible(byRole('group', 'Created By is any of Avery Owner (me)'));

    waitForDatabase($page, fn (): bool => count(data_get(($this->stored)('filters', CrmEntity::People), 'conditions.rules', [])) === 2);

    $page->navigate("/app/{$this->workspace->slug}/people")
        ->assertVisible(chipPart('Company is any of Acme Robotics', 'value').' >> [data-filter-mark] >> svg')
        ->assertVisible(chipPart('Created By is any of Avery Owner (me)', 'value').' >> [data-filter-mark] >> img')
        ->assertSeeIn(chipPart('Created By is any of Avery Owner (me)', 'value'), 'Avery Owner (me)')
        ->assertNoJavaScriptErrors();

    $chips = [
        boxOf($page, byRole('group', 'Company is any of Acme Robotics')),
        boxOf($page, byRole('group', 'Created By is any of Avery Owner (me)')),
    ];

    expect($chips[1]['height'])->toBe($chips[0]['height'])
        ->and($chips[1]['height'])->toBeLessThanOrEqual(30.0);
});

it('anchors the condition, value and more popovers to the segment that opened them', function (): void {
    $chip = 'Company contains a rather long value to widen the chip';
    $page = openCompaniesList($this->owner, companiesFilterQuery(companiesRules([['field' => 'name', 'condition' => 'contains', 'value' => 'a rather long value to widen the chip']])));

    foreach ([
        [chipPart($chip, 'condition'), byRole('listbox', 'Conditions for Company'), false],
        [chipPart($chip, 'value'), byRole('dialog', "Value for {$chip}"), false],
        [byRole('button', "More options for {$chip}"), byRole('menu', "Options for {$chip}"), true],
    ] as [$trigger, $panel, $alignsRight]) {
        $page->click($trigger)->assertVisible($panel)->wait(0.3);

        $anchor = boxOf($page, $trigger);
        $box = boxOf($page, $panel);
        $right = fn (array $place): float => $place['x'] + $place['width'];

        expect(abs($alignsRight ? $right($box) - $right($anchor) : $box['x'] - $anchor['x']))->toBeLessThanOrEqual(1.0)
            ->and(abs($box['y'] - $anchor['y'] - $anchor['height'] - 6))->toBeLessThanOrEqual(1.0);
    }

    $page->assertNoJavaScriptErrors();
});

it('shifts a value popover left instead of clipping it at the right edge', function (): void {
    $page = openCompaniesList($this->owner, nameRules(8), 1100)
        ->assertVisible(byRole('group', 'Company contains chip7'));

    $page->script('document.querySelector(`'.FILTER_STRIP.'`).scrollLeft = 99999');
    $page->click(chipPart('Company contains chip7', 'value'))
        ->assertVisible(byRole('dialog', 'Value for Company contains chip7'))
        ->wait(0.3);

    $box = boxOf($page, byRole('dialog', 'Value for Company contains chip7'));

    expect($box['x'])->toBeGreaterThanOrEqual(0.0)
        ->and($box['x'] + $box['width'])->toBeLessThanOrEqual(1100.0);
    $page->assertNoJavaScriptErrors();
});

it('swaps a company logo that fails to load for the company icon in the list and in the chip', function (): void {
    $media = $this->companies['Acme Robotics']->addMediaFromString(onePixelPng())->usingFileName('logo-that-fails-to-load.png')->toMediaCollection(Company::LOGO_MEDIA_COLLECTION);
    unlink($media->getPath());

    $option = inRole('listbox', 'Value for Company is any of', byRole('option', 'Acme Robotics'));
    $value = chipPart('Company is any of Acme Robotics', 'value');

    addCompaniesChip(openOn($this->owner, $this->workspace, 'people'), 'Company', 'is any of')
        ->assertVisible("{$option} >> [data-filter-mark] >> svg")
        ->assertMissing("{$option} >> [data-filter-mark] >> img")
        ->click($option)
        ->assertVisible("{$value} >> [data-filter-mark] >> svg")
        ->assertMissing("{$value} >> [data-filter-mark] >> img")
        ->assertNoJavaScriptErrors();
});

it('shows the first long name truncated and a whole plus count instead of squeezing the second name', function (): void {
    $long = 'VER1111 Northwestern Regional Renewable Energy Holdings';
    seedCompanies($this->owner, [$long, 'Airbnb']);

    pickCompanies(openOn($this->owner, $this->workspace, 'people'), [$long, 'Airbnb'])
        ->assertScript('document.querySelectorAll("[data-filter-segment=value] [data-filter-mark]").length', 1)
        ->assertScript('(() => { const label = document.querySelector("[data-filter-segment=value] [data-filter-mark]").nextElementSibling; return [label.textContent.trim(), label.scrollWidth > label.clientWidth]; })()', [$long, true])
        ->assertScript('(() => { const segment = document.querySelector("[data-filter-segment=value]"); const more = [...segment.querySelectorAll("span")].find((part) => part.children.length === 0 && part.textContent.trim() === "+1"); const box = more.getBoundingClientRect(); return more.scrollWidth <= more.clientWidth && box.width > 0 && box.right <= segment.getBoundingClientRect().right; })()', true)
        ->assertNoJavaScriptErrors();
});

it('shows two whole short names with their marks, a visible comma and a plus count', function (): void {
    $names = ['Airbnb', 'Stripe', 'Figma', 'Heh'];
    seedCompanies($this->owner, $names);

    pickCompanies(openOn($this->owner, $this->workspace, 'people'), $names)
        ->assertSeeIn('[data-filter-segment=value]', '+2')
        ->assertScript('[...document.querySelectorAll("[data-filter-segment=value] [data-filter-mark]")].map((mark) => mark.nextElementSibling).map((label) => [label.textContent.trim(), label.scrollWidth <= label.clientWidth])', [['Airbnb', true], ['Stripe', true]])
        ->assertScript('(() => { const comma = [...document.querySelectorAll("[data-filter-segment=value] span")].find((part) => part.children.length === 0 && part.textContent.trim() === ","); const second = document.querySelectorAll("[data-filter-segment=value] [data-filter-mark]")[1].getBoundingClientRect(); const box = comma.getBoundingClientRect(); return box.width > 0 && box.right <= second.left; })()', true)
        ->assertNoJavaScriptErrors();
});

it('turns the sort control icon to the sort direction', function (): void {
    $page = openCompaniesList($this->owner)
        ->assertScript(shownIcon('Sort'), [iconPaths('lucide-arrow-down-wide-narrow')])
        ->click(byRole('button', 'Sort'));

    pickSort($page, 'Company')
        ->assertScript(shownIcon('Sorted by Company, ascending'), [iconPaths('lucide-arrow-up-narrow-wide')])
        ->click(byRole('button', 'Company, ascending. Switch direction'))
        ->assertScript(shownIcon('Sorted by Company, descending'), [iconPaths('lucide-arrow-down-wide-narrow')])
        ->assertNoJavaScriptErrors();
});

it('lists the viewer once whichever way the rule stores them, and unchecks both', function (): void {
    $rules = companiesRules([['field' => 'creator', 'condition' => 'is_any_of', 'value' => ['@me', (string) $this->owner->getKey()]]]);
    $chip = 'Created By is any of Avery Owner (me)';
    $options = "Value for {$chip}";

    $page = openCompaniesList($this->owner, companiesFilterQuery($rules))
        ->assertVisible(byRole('group', $chip))
        ->click(chipPart($chip, 'value'))
        ->assertScript(visibleNamesOf('option', $options), ['Avery Owner (me)'])
        ->assertAttribute(inRole('listbox', $options, byRole('option', 'Avery Owner (me)')), 'aria-selected', 'true')
        ->click(inRole('listbox', $options, byRole('option', 'Avery Owner (me)')))
        ->assertVisible(inRole('group', 'Created By is any of', byRole('button', 'Select value')))
        ->assertAttribute(inRole('listbox', 'Value for Created By is any of', byRole('option', 'Avery Owner (me)')), 'aria-selected', 'false');

    waitForDatabase($page, fn (): bool => ($this->stored)('filters') !== null && data_get(($this->stored)('filters'), 'conditions.rules', []) === []);

    expect(data_get(($this->stored)('filters'), 'conditions.rules', []))->toBe([]);
    $page->assertNoJavaScriptErrors();
});

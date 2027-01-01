<?php

declare(strict_types=1);

use App\Web\Records\Controllers\RecordTableController;

mutates(RecordTableController::class);

beforeEach(function (): void {
    $this->travelTo('2026-11-13 10:00:00');
    $this->owner = companiesOwner();
    $this->names = ['Acme Robotics', 'Globex', 'Initech'];
    seedCompanies($this->owner, $this->names);
});

it('marks the table busy while a sort change from the bar is in flight and clears it when the response lands', function (): void {
    $page = openCompaniesList($this->owner)
        ->assertScript(companiesShownIn($this->names), $this->names);

    $page->script(slowRequest('PUT', '/companies/table', sendAfter: 1500));

    $page->click(byRole('button', 'Sort'))
        ->click(inRole('listbox', 'Sort by', byRole('option', 'Company')))
        ->assertScript('document.querySelector("table").closest("[aria-busy=true]") !== null', true)
        ->assertScript('document.querySelector("table").closest("[aria-busy=true]") === null', true)
        ->assertScript(companiesShownIn($this->names, inOrder: true), $this->names)
        ->assertNoJavaScriptErrors();
});

it('names a chip after an attribute whose name holds a replacement pattern', function (): void {
    companyAttribute($this->owner, 'cost_total', 'Cost $& total', 'text');

    addCompaniesChip(openCompaniesList($this->owner), 'Cost $& total', 'contains')
        ->type(byPlaceholder('Type a value'), 'x')
        ->assertVisible(byRole('group', 'Cost $& total contains x'))
        ->assertVisible(byRole('button', 'More options for Cost $& total contains x'))
        ->assertNoJavaScriptErrors();
});

it('gives a chip value the full text it shows', function (): void {
    $value = 'Quarterly enterprise renewals across every region and every partner we sell through';

    addCompaniesChip(openCompaniesList($this->owner), 'Company', 'contains')
        ->type(byPlaceholder('Type a value'), $value)
        ->assertAttribute(chipPart("Company contains {$value}", 'value'), 'title', $value)
        ->assertScript('(() => { const text = document.querySelector("[data-filter-segment=value] span"); return text.scrollWidth > text.clientWidth; })()', true)
        ->assertNoJavaScriptErrors();
});

it('draws a dashed sort and a dashed filter button when no filter is set', function (): void {
    openCompaniesList($this->owner)
        ->assertScript(buttonText('Sort'), 'Sort')
        ->assertScript(buttonText('Add filter'), 'Filter')
        ->assertEnabled(byRole('button', 'Sort'))
        ->assertScript('[...document.querySelectorAll(`'.FILTER_STRIP.' button`)].map((button) => getComputedStyle(button).borderStyle)', ['dashed', 'dashed'])
        ->assertNoJavaScriptErrors();
});

it('leaves the list and the view alone while a chip is unfinished', function (): void {
    $view = companiesView($this->owner, 'Hot leads', ['sort' => 'created_at:asc']);

    $page = addCompaniesChip(openCompaniesList($this->owner, "?view={$view->getKey()}"), 'Company', 'contains')
        ->assertVisible(inRole('group', 'Company contains', byRole('button', 'Select value')))
        ->assertVisible(byRole('button', 'Hot leads, switch view'))
        ->wait(0.6)
        ->assertScript(companiesShownIn($this->names), $this->names)
        ->assertNoJavaScriptErrors();

    expect(data_get($view->refresh()->state->filters, 'conditions.rules', []))->toBe([])
        ->and($view->state->sort)->toBe('created_at:asc');
});

it('tells an empty list which filters hid its records and clears them', function (): void {
    addCompaniesChip(openCompaniesList($this->owner), 'Company', 'contains')
        ->type(byPlaceholder('Type a value'), 'zzqx')
        ->assertSee('No companies match this view')
        ->click(byRole('button', 'Clear filters'))
        ->assertMissing(byRole('group', 'Company contains zzqx'))
        ->assertDontSee('No companies match this view')
        ->assertScript(companiesShownIn($this->names), $this->names)
        ->assertNoJavaScriptErrors();
});

it('adds a chip with the keyboard alone and returns focus to the control that opened each list', function (): void {
    $conditions = fn (string $condition): string => inRole('listbox', 'Conditions for Company', byRole('option', $condition));

    openCompaniesList($this->owner)
        ->keys(byRole('button', 'Add filter'), 'Enter')
        ->assertScript(focusedName(), 'Filter by…')
        ->keys(byPlaceholder('Filter by…'), 'Escape')
        ->assertScript(focusedName(), 'Add filter')
        ->keys(byRole('button', 'Add filter'), 'Enter')
        ->type(byPlaceholder('Filter by…'), 'Compan')
        ->keys(byPlaceholder('Filter by…'), 'Enter')
        ->assertScript(focusedName(), 'contains')
        ->keys($conditions('contains'), 'ArrowDown')
        ->assertScript(focusedName(), 'does not contain')
        ->keys($conditions('does not contain'), 'ArrowDown')
        ->assertScript(focusedName(), 'starts with')
        ->keys($conditions('starts with'), 'Enter')
        ->assertScript(focusedName(), 'Company starts with')
        ->type(byPlaceholder('Type a value'), 'gl')
        ->keys(byPlaceholder('Type a value'), 'Enter')
        ->assertMissing(byPlaceholder('Type a value'))
        ->assertScript(focusedName(), 'gl')
        ->assertScript(companiesShownIn($this->names), ['Globex'])
        ->assertNoJavaScriptErrors();
});

it('reaches every chip control with Tab and names each one', function (): void {
    $names = [
        'Change field for Company contains glo',
        'contains',
        'glo',
        'More options for Company contains glo',
        'Add filter',
    ];

    $page = openCompaniesList($this->owner, companiesFilterQuery(companiesRules([['field' => 'name', 'condition' => 'contains', 'value' => 'glo']])))
        ->assertScript(buttonsIn('Filters'), ['Sort', ...$names]);

    $from = byRole('button', 'Sort');

    foreach ($names as $name) {
        $page->keys($from, 'Tab')->assertScript(focusedName(), $name);
        $from = inRole('group', 'Filters', byRole('button', $name));
    }

    $page->assertNoJavaScriptErrors();
});

it('closes a list on Tab past its last option without trapping focus', function (): void {
    openCompaniesList($this->owner)
        ->click(byRole('button', 'Add filter'))
        ->assertVisible(byRole('listbox', 'Add filter'))
        ->keys(inRole('listbox', 'Add filter', byRole('option', 'Deleted records')), 'Tab')
        ->assertMissing(byRole('listbox', 'Add filter'))
        ->assertScript('document.activeElement !== document.body', true)
        ->assertNoJavaScriptErrors();
});

it('opens the field list as a sheet on a phone with the keyboard closed and every option inside it', function (): void {
    $page = openOn($this->owner, $this->owner->currentWorkspace, 'companies', 390, 664);

    openPhoneTool($page, 'filter')
        ->assertVisible(byPlaceholder('Filter by…'))
        ->assertScript('getComputedStyle(document.querySelector(`[placeholder="Filter by…"]`)).fontSize', '16px')
        ->assertScript('document.activeElement.closest("[role=dialog], [role=listbox]") !== null && document.activeElement.tagName !== "INPUT"', true);

    $inSheet = <<<'JS'
        (() => {
            const list = [...document.querySelectorAll('[role=listbox][aria-label="Add filter"]')].find((element) => element.checkVisibility());
            const sheet = list.closest('[data-react-sheet]');
            const box = sheet.getBoundingClientRect();
            const last = [...list.querySelectorAll('[role=option]')].at(-1);

            last.scrollIntoView({ block: 'nearest' });

            const lastBox = last.getBoundingClientRect();
            const hit = document.elementFromPoint(lastBox.left + lastBox.width / 2, lastBox.top + lastBox.height / 2);

            return {
                isSheet: Math.round(box.width) === innerWidth && Math.round(box.bottom) === innerHeight,
                last: last.innerText.trim(),
                inside: lastBox.bottom <= innerHeight && lastBox.top >= box.top,
                reachable: last.contains(hit),
            };
        })()
    JS;

    $page->assertScript($inSheet, ['isSheet' => true, 'last' => 'Deleted records', 'inside' => true, 'reachable' => true])
        ->assertNoJavaScriptErrors();
});

it('keeps the filter row on one scrolling line however many chips it holds', function (int $width, int $height): void {
    $stripHeight = 'document.querySelector(`'.FILTER_STRIP.'`).getBoundingClientRect().height';
    $slug = $this->owner->currentWorkspace->slug;

    $page = openOn($this->owner, $this->owner->currentWorkspace, 'companies'.nameRules(1), $width, $height)
        ->assertVisible(byRole('group', 'Company contains chip0'));
    $single = $page->script($stripHeight);

    $page->navigate("/app/{$slug}/companies".nameRules(8))
        ->assertVisible(byRole('group', 'Company contains chip7'))
        ->assertScript($stripHeight, $single)
        ->assertScript('(() => { const strip = document.querySelector(`'.FILTER_STRIP.'`); const tops = [...strip.querySelectorAll("[data-filter-chip]")].map((chip) => chip.getBoundingClientRect().top); return strip.scrollWidth > strip.clientWidth && strip.offsetHeight === strip.clientHeight && tops.length === 8 && tops.every((top) => Math.abs(top - tops[0]) < 2); })()', true)
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
        ->assertNoJavaScriptErrors();
})->with([[1440, 900], [390, 844]]);

it('scrolls the add button into view when its field list opens', function (): void {
    $add = 'document.querySelector(`'.FILTER_STRIP.' [aria-label="Add filter"]`)';
    $page = openCompaniesList($this->owner, nameRules(8))
        ->assertVisible(byRole('group', 'Company contains chip7'));

    $page->script('(() => { const strip = document.querySelector(`'.FILTER_STRIP.'`); strip.scrollLeft = strip.scrollWidth; strip.scrollLeft -= strip.getBoundingClientRect().right - 12 - '.$add.'.getBoundingClientRect().left; })()');
    $page->assertScript(stripShows($add), false);

    $page->script("(() => { const box = {$add}.getBoundingClientRect(); document.elementFromPoint(box.left + 6, box.top + box.height / 2).closest('button').click(); })()");
    $page->assertVisible(byRole('listbox', 'Add filter'))
        ->assertScript(stripShows($add), true)
        ->assertNoJavaScriptErrors();
});

it('opens a chip menu from the right edge of the scrolled row without clipping it', function (): void {
    $chip = 'Company contains chip7';
    $page = openCompaniesList($this->owner, nameRules(8))
        ->assertVisible(byRole('group', $chip));

    $page->script('document.querySelector(`'.FILTER_STRIP.'`).scrollLeft = 99999');

    $inside = <<<'JS'
        (() => {
            const menu = [...document.querySelectorAll('[role=menu][aria-label="Options for Company contains chip7"]')].find((element) => element.checkVisibility());

            if (!menu) {
                return false;
            }

            const box = menu.getBoundingClientRect();
            const chip = document.querySelector('[role=group][aria-label="Company contains chip7"]').getBoundingClientRect();
            const corners = [[box.left + 6, box.top + 6], [box.right - 6, box.top + 6], [box.left + 6, box.bottom - 6], [box.right - 6, box.bottom - 6]];

            return corners.every(([x, y]) => menu.contains(document.elementFromPoint(x, y)))
                && Math.abs(box.right - chip.right) <= 1
                && Math.abs(box.top - chip.bottom - 6) <= 1;
        })()
    JS;

    $page->click(byRole('button', "More options for {$chip}"))
        ->assertScript($inside, true)
        ->assertNoJavaScriptErrors();
});

it('opens a chip menu from a mouse click on a control under the fade', function (): void {
    $more = byRole('button', 'More options for Company contains chip3');
    $page = openCompaniesList($this->owner, nameRules(8))
        ->assertVisible(byRole('group', 'Company contains chip7'));

    $page->script('(() => { const strip = document.querySelector(`'.FILTER_STRIP.'`); const more = strip.querySelector(`[aria-label="More options for Company contains chip3"]`); strip.scrollLeft = 0; strip.scrollLeft += more.getBoundingClientRect().right - (strip.getBoundingClientRect().right - 4); })()');

    $page->assertScript('document.querySelector(`'.FILTER_STRIP.'`).parentElement.hasAttribute("data-fade-end")', true)
        ->click($more)
        ->assertVisible(byRole('menu', 'Options for Company contains chip3'))
        ->assertNoJavaScriptErrors();
});

it('shows the title column icon in view settings like every other column', function (): void {
    openViewSettings(openCompaniesList($this->owner))
        ->assertVisible(settingsRow('name'))
        ->assertScript('(() => { const rows = [...document.querySelectorAll(`[role=group][aria-label="View settings"] :is([data-drag-key], [data-column-pinned])`)]; return rows.length > 1 && rows.every((row) => row.querySelector("[data-row-menu]").previousElementSibling.previousElementSibling.matches("svg")); })()', true)
        ->assertNoJavaScriptErrors();
});

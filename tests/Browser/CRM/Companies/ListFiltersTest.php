<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Models\Company;
use App\Models\People;
use App\Models\TablePreference;
use App\Web\Records\Controllers\RecordTableController;

mutates(RecordTableController::class);

pest()->group('webkit');

beforeEach(function (): void {
    $this->travelTo('2026-11-13 10:00:00');
    $this->owner = companiesOwner();
    $this->names = ['Acme Robotics', 'Globex', 'Initech'];
    $this->companies = seedCompanies($this->owner, $this->names);
});

it('keeps the bar on one line and finds fields by any part of their label', function (): void {
    companyAttribute($this->owner, 'about', 'About', 'textarea');
    rememberCompaniesTable($this->owner, ['labels' => ['name' => 'Account name']]);

    $page = openCompaniesList($this->owner)
        ->assertScript(buttonsIn('Filters'), ['Sort', 'Add filter'])
        ->assertScript(buttonText('Add filter'), 'Filter')
        ->assertMissing('internal:role=main >> internal:role=searchbox')
        ->click(byRole('button', 'Add filter'))
        ->assertScript(visibleNamesOf('option', 'Add filter'), [
            'Account name', 'Creation Date', 'Last Update', 'Creation source', 'Created By', 'Account Owner',
            'People', 'Opportunities', 'ICP', 'Domains', 'LinkedIn', 'Deleted records',
        ])
        ->type(byPlaceholder('Filter by…'), 'REAT')
        ->assertScript(visibleNamesOf('option', 'Add filter'), ['Creation Date', 'Creation source', 'Created By'])
        ->type(byPlaceholder('Filter by…'), 'about')
        ->assertSee('No field matches')
        ->type(byPlaceholder('Filter by…'), 'pport');

    $page->keys(byPlaceholder('Filter by…'), 'Enter')
        ->assertVisible(byRole('listbox', 'Conditions for Opportunities'))
        ->assertVisible(byRole('group', 'Opportunities'))
        ->assertScript(buttonText('Add filter'), '');

    $rules = array_map(static fn (int $index): array => ['field' => 'name', 'condition' => 'contains', 'value' => "chip{$index}"], range(0, 5));

    $page->navigate("/app/{$this->owner->currentWorkspace->slug}/companies".companiesFilterQuery(companiesRules($rules)))
        ->resize(900, 900)
        ->assertVisible(byRole('group', 'Account name contains chip5'));

    $bar = boxOf($page, byRole('group', 'Filters'));
    $chip = boxOf($page, byRole('group', 'Account name contains chip0'));
    $last = boxOf($page, byRole('group', 'Account name contains chip5'));

    expect($bar['height'])->toBeLessThan($chip['height'] * 2)
        ->and($last['x'] + $last['width'])->toBeGreaterThan($bar['x'] + $bar['width']);

    $page->keys(byRole('button', 'More options for Account name contains chip4'), 'Tab')
        ->assertScript(focusedName(), 'Change field for Account name contains chip5')
        ->assertScript('(() => { const bar = [...document.querySelectorAll("[role=group]")].find((group) => group.getAttribute("aria-label") === "Filters").getBoundingClientRect(); const box = document.activeElement.getBoundingClientRect(); return box.left >= bar.left && box.right <= bar.right; })()', true)
        ->assertNoJavaScriptErrors();
});

it('filters only once a chip is complete and keeps the rule in the address and the member memory', function (): void {
    $slug = $this->owner->currentWorkspace->slug;

    $page = openCompaniesList($this->owner)
        ->assertScript(companiesShownIn($this->names), $this->names)
        ->click(byRole('button', 'Add filter'))
        ->click(inRole('listbox', 'Add filter', byRole('option', 'Company')))
        ->assertVisible(inRole('group', 'Company', byRole('button', 'Select condition')))
        ->click(inRole('listbox', 'Conditions for Company', byRole('option', 'contains')))
        ->assertVisible(inRole('group', 'Company contains', byRole('button', 'Select value')))
        ->assertVisible(byRole('dialog', 'Value for Company contains'))
        ->assertScript(companiesShownIn($this->names), $this->names)
        ->assertScript(queryValue('filters[conditions][rules][0][field]'), null)
        ->type(byPlaceholder('Type a value'), 'acme')
        ->assertVisible(byRole('group', 'Company contains acme'))
        ->assertScript(companiesShownIn($this->names), ['Acme Robotics'])
        ->assertScript(queryValue('filters[conditions][match]'), 'all')
        ->assertScript(queryValue('filters[conditions][rules][0][field]'), 'name')
        ->assertScript(queryValue('filters[conditions][rules][0][condition]'), 'contains')
        ->assertScript(queryValue('filters[conditions][rules][0][value]'), 'acme');

    $page->keys(byPlaceholder('Type a value'), 'Enter')
        ->assertMissing(byPlaceholder('Type a value'))
        ->click(inRole('group', 'Company contains acme', byRole('button', 'acme')))
        ->type(byPlaceholder('Type a value'), 'glo');

    $page->keys(byPlaceholder('Type a value'), 'Escape')
        ->assertMissing(byPlaceholder('Type a value'))
        ->assertScript(focusedName(), 'glo')
        ->assertVisible(byRole('group', 'Company contains glo'))
        ->assertScript(companiesShownIn($this->names), ['Globex']);

    $stored = fn (): mixed => data_get(TablePreference::query()->withoutGlobalScopes()->whereBelongsTo($this->owner)->first()?->state?->filters, 'conditions.rules.0.value');
    waitForDatabase($page, fn (): bool => $stored() === 'glo');

    expect($stored())->toBe('glo');

    $page->navigate("/app/{$slug}/companies")
        ->assertVisible(byRole('group', 'Company contains glo'))
        ->assertScript(companiesShownIn($this->names), ['Globex'])
        ->assertNoJavaScriptErrors();
});

it('offers the conditions of each kind of field in order', function (): void {
    companyAttribute($this->owner, 'employees', 'Employees', 'number');
    companyAttribute($this->owner, 'stage', 'Stage', 'select', ['Lead', 'Customer']);
    companyAttribute($this->owner, 'markets', 'Markets', 'multi-select', ['Retail', 'Energy']);
    companyAttribute($this->owner, 'about', 'About', 'textarea');

    $text = ['contains', 'does not contain', 'starts with', 'ends with', 'is', 'is not', 'is empty', 'is not empty'];
    $choice = ['is any of', 'is none of', 'is empty', 'is not empty'];

    $page = openCompaniesList($this->owner);

    foreach ([
        'Company' => $text,
        'Domains' => $text,
        'Employees' => ['is', 'is not', 'greater than', 'greater than or equal to', 'less than', 'less than or equal to', 'is empty', 'is not empty'],
        'Creation Date' => ['is', 'before', 'at or before', 'after', 'at or after', 'in the past', 'in the next', 'this', 'is empty', 'is not empty'],
        'Creation source' => $choice,
        'Stage' => $choice,
        'Markets' => ['has any of', 'has none of', 'is empty', 'is not empty'],
        'ICP' => ['is checked', 'is not checked'],
        'Account Owner' => $choice,
        'People' => $choice,
    ] as $field => $conditions) {
        $page->click(byRole('button', 'Add filter'))
            ->click(inRole('listbox', 'Add filter', byRole('option', $field)))
            ->assertScript(visibleNamesOf('option', "Conditions for {$field}"), $conditions);

        $page->keys(inRole('listbox', "Conditions for {$field}", byRole('option', $conditions[0])), 'Escape')
            ->assertMissing(byRole('listbox', "Conditions for {$field}"));
    }

    $page->click(byRole('button', 'Add filter'))
        ->type(byPlaceholder('Filter by…'), 'About')
        ->assertSee('No field matches')
        ->assertNoJavaScriptErrors();
});

it('opens the value editor that fits each kind of field', function (): void {
    $employees = companyAttribute($this->owner, 'employees', 'Employees', 'number');
    setCompanyAttribute($this->owner, $this->companies['Globex'], $employees, 500);
    setCompanyAttribute($this->owner, $this->companies['Initech'], $employees, 20);

    $page = addCompaniesChip(openCompaniesList($this->owner), 'Employees', 'greater than')
        ->type(byPlaceholder('0'), '100')
        ->assertScript(companiesShownIn($this->names), ['Globex']);

    $page->keys(byPlaceholder('0'), 'Enter')
        ->assertMissing(byRole('dialog', 'Value for Employees greater than 100'));

    removeCompaniesChip($page, 'Employees greater than 100')
        ->assertScript(companiesShownIn($this->names), $this->names);

    addCompaniesChip($page, 'Company', 'contains')
        ->assertAttribute(byPlaceholder('Type a value'), 'maxlength', '255');
    removeCompaniesChip($page, 'Company contains');

    addCompaniesChip($page, 'Creation Date', 'is')
        ->click(inRole('dialog', 'Value for Creation Date is', byRole('button', 'Today')))
        ->assertVisible(byRole('group', 'Creation Date is today'))
        ->assertScript(queryValue('filters[conditions][rules][0][value]'), '@today')
        ->assertScript(companiesShownIn($this->names), $this->names);
    removeCompaniesChip($page, 'Creation Date is today');

    addCompaniesChip($page, 'Creation Date', 'in the past')
        ->assertValue(byRole('combobox', 'Unit'), 'days')
        ->assertSee('Stays relative when this view is saved.')
        ->type(byRole('spinbutton', 'Amount'), '3651')
        ->assertVisible(inRole('group', 'Creation Date in the past', byRole('button', 'Select value')))
        ->type(byRole('spinbutton', 'Amount'), '30')
        ->assertVisible(byRole('group', 'Creation Date in the past 30 days'));
    removeCompaniesChip($page, 'Creation Date in the past 30 days');

    addCompaniesChip($page, 'Creation Date', 'this')
        ->assertScript(visibleNamesOf('option', 'Creation Date this'), ['day', 'week', 'month', 'quarter', 'year'])
        ->assertSee('Stays relative when this view is saved.')
        ->click(inRole('listbox', 'Creation Date this', byRole('option', 'week')))
        ->assertMissing(byRole('listbox', 'Creation Date this'))
        ->assertVisible(byRole('group', 'Creation Date this week'));
    removeCompaniesChip($page, 'Creation Date this week');

    addCompaniesChip($page, 'Creation source', 'is any of')
        ->click(inRole('listbox', 'Value for Creation source is any of', byRole('option', 'Data Import')))
        ->assertVisible(byRole('group', 'Creation source is any of Data Import'))
        ->assertVisible(byRole('listbox', 'Value for Creation source is any of Data Import'))
        ->assertAttribute(inRole('listbox', 'Value for Creation source is any of Data Import', byRole('option', 'Data Import')), 'aria-selected', 'true')
        ->assertNoJavaScriptErrors();
});

it('searches members, shows me first and keeps picked options on top', function (): void {
    companiesMember($this->owner, WorkspaceRole::Member, 'Mina Member', 'mina.member@example.com');
    companiesMember($this->owner, WorkspaceRole::Member, 'Zed Member', 'zed.member@example.com');
    companyAttribute($this->owner, 'region', 'Region', 'select', ['North', 'South', 'East', 'West', 'Central', 'Coast', 'Inland', 'Islands', 'Overseas']);
    companyAttribute($this->owner, 'stage', 'Stage', 'select', ['Lead', 'Customer']);

    $owners = 'Value for Account Owner is any of';

    $page = addCompaniesChip(openCompaniesList($this->owner), 'Account Owner', 'is any of')
        ->assertVisible(byPlaceholder('Search options…'))
        ->assertScript(visibleNamesOf('option', $owners), ['Avery Owner (me)', 'Mina Member', 'Zed Member'])
        ->click(inRole('listbox', $owners, byRole('option', 'Zed Member')))
        ->assertVisible(byRole('group', 'Account Owner is any of Zed Member'));

    $owners = 'Value for Account Owner is any of Zed Member';

    $page->type(byPlaceholder('Search options…'), 'mina')
        ->assertScript(visibleNamesOf('option', $owners), ['Zed Member', 'Mina Member'])
        ->type(byPlaceholder('Search options…'), '')
        ->assertScript(visibleNamesOf('option', $owners), ['Avery Owner (me)', 'Zed Member', 'Mina Member'])
        ->click(inRole('listbox', $owners, byRole('option', 'Avery Owner (me)')))
        ->assertScript(queryValue('filters[conditions][rules][0][value][1]'), '@me');

    addCompaniesChip($page, 'Region', 'is any of')
        ->type(byPlaceholder('Search options…'), 'zzz')
        ->assertSee('Nothing found');

    addCompaniesChip($page, 'Stage', 'is any of')
        ->assertVisible(byRole('option', 'Lead'))
        ->assertMissing(byPlaceholder('Search options…'))
        ->assertNoJavaScriptErrors();
});

it('shows two values then a count, and marks a deleted record', function (): void {
    $region = companyAttribute($this->owner, 'region', 'Region', 'select', ['North', 'South', 'East']);
    $gone = People::factory()->recycle([$this->owner, $this->owner->currentWorkspace])->create(['name' => 'Pat Gone']);
    $gone->delete();

    $query = companiesFilterQuery(companiesRules([
        ['field' => 'custom_attributes.region', 'condition' => 'is_any_of', 'value' => array_map(static fn (string $name): string => companyAttributeOption($region, $name), ['North', 'South', 'East'])],
        ['field' => 'people', 'condition' => 'is_any_of', 'value' => [$gone->getKey()]],
    ]));

    openCompaniesList($this->owner, $query)
        ->assertScript(buttonsIn('Filters'), [
            'Sort',
            'Change field for Region is any of North, South +1',
            'is any of',
            'North, South +1',
            'More options for Region is any of North, South +1',
            'Change field for People is any of Pat Gone (deleted)',
            'is any of',
            'Pat Gone (deleted)',
            'More options for People is any of Pat Gone (deleted)',
            'Add filter',
        ])
        ->assertNoJavaScriptErrors();
});

it('changes the field or the condition of a chip and removes it', function (): void {
    $page = openCompaniesList($this->owner, companiesFilterQuery(companiesRules([['field' => 'name', 'condition' => 'contains', 'value' => 'glo']])))
        ->assertScript(companiesShownIn($this->names), ['Globex'])
        ->click(inRole('group', 'Company contains glo', byRole('button', 'contains')))
        ->click(inRole('listbox', 'Conditions for Company', byRole('option', 'starts with')))
        ->assertVisible(byRole('group', 'Company starts with glo'))
        ->click(inRole('group', 'Company starts with glo', byRole('button', 'starts with')))
        ->click(inRole('listbox', 'Conditions for Company', byRole('option', 'is empty')))
        ->assertScript(buttonsIn('Company is empty'), ['Change field for Company is empty', 'is empty', 'More options for Company is empty'])
        ->assertScript(companiesShownIn($this->names), [])
        ->click(byRole('button', 'Change field for Company is empty'))
        ->click(inRole('listbox', 'Change field for Company is empty', byRole('option', 'Domains')))
        ->assertVisible(inRole('group', 'Domains', byRole('button', 'Select condition')))
        ->assertScript(companiesShownIn($this->names), $this->names);

    removeCompaniesChip($page, 'Domains')
        ->assertMissing(byRole('group', 'Domains'))
        ->assertScript(focusedName(), 'Add filter')
        ->assertNoJavaScriptErrors();
});

it('reads rules and the deleted mode back from the address and drops a rule it cannot use', function (): void {
    Company::factory()->recycle([$this->owner, $this->owner->currentWorkspace])->create(['name' => 'Umbrella'])->delete();

    $query = companiesFilterQuery([
        ...companiesRules([
            ['field' => 'name', 'condition' => 'contains', 'value' => 'e'],
            ['field' => 'nope', 'condition' => 'contains', 'value' => 'x'],
        ]),
        'trashed' => ['value' => 0],
    ]);

    openCompaniesList($this->owner, $query)
        ->assertScript(visibleNamesOf('group', 'Filters'), ['Company contains e', 'Deleted records, only'])
        ->assertScript(companiesShownIn([...$this->names, 'Umbrella']), ['Umbrella'])
        ->assertNoJavaScriptErrors();
});

it('marks the table busy while a filter change is on its way', function (): void {
    $page = openCompaniesList($this->owner)
        ->assertScript(companiesShownIn($this->names), $this->names);

    $page->script('(() => { const fetch = window.fetch; window.fetch = (...args) => new Promise((resolve) => setTimeout(resolve, 1500)).then(() => fetch(...args)); const send = XMLHttpRequest.prototype.send; XMLHttpRequest.prototype.send = function (...args) { setTimeout(() => send.apply(this, args), 1500); }; })()');

    addCompaniesChip($page, 'Company', 'contains')
        ->type(byPlaceholder('Type a value'), 'acme')
        ->assertScript('document.querySelector("table")?.closest("[aria-busy=true]") !== null', true)
        ->assertScript(companiesShownIn($this->names), ['Acme Robotics'])
        ->assertScript('document.querySelector("table")?.closest("[aria-busy=true]") === null', true)
        ->assertNoJavaScriptErrors();
});

it('keeps one popover open and closes it on Escape or a click elsewhere', function (): void {
    $page = openCompaniesList($this->owner)
        ->click(byRole('button', 'Add filter'))
        ->assertVisible(byRole('listbox', 'Add filter'))
        ->click(byRole('button', 'Sort'))
        ->assertVisible(byRole('dialog', 'Sort by'))
        ->assertMissing(byRole('listbox', 'Add filter'));

    $page->keys(byPlaceholder('Sort by…'), 'Escape')
        ->assertMissing(byRole('dialog', 'Sort by'))
        ->assertScript(focusedName(), 'Sort')
        ->click(byRole('button', 'Add filter'))
        ->assertVisible(byRole('listbox', 'Add filter'))
        ->click(byRole('heading', 'Companies'))
        ->assertMissing(byRole('listbox', 'Add filter'))
        ->click(byRole('button', 'Add filter'))
        ->assertVisible(byRole('listbox', 'Add filter'))
        ->click('internal:role=columnheader[name="Account Owner"i]')
        ->assertMissing(byRole('listbox', 'Add filter'))
        ->assertNoJavaScriptErrors();
});

it('clears every chip and the deleted mode from the empty list but keeps the sort', function (): void {
    rememberCompaniesTable($this->owner, ['sort' => 'name:desc']);

    $query = companiesFilterQuery([
        ...companiesRules([['field' => 'name', 'condition' => 'contains', 'value' => 'zzz']]),
        'trashed' => ['value' => 1],
    ]);

    openCompaniesList($this->owner, $query)
        ->assertVisible(byRole('button', 'Sorted by Company, descending'))
        ->assertVisible(byRole('button', 'Clear filters'))
        ->assertMissing(inRole('group', 'Filters', byRole('button', 'Clear filters')))
        ->click(byRole('button', 'Clear filters'))
        ->assertScript(visibleNamesOf('group', 'Filters'), [])
        ->assertScript(companiesShownIn($this->names, inOrder: true), ['Initech', 'Globex', 'Acme Robotics'])
        ->assertVisible(byRole('button', 'Sorted by Company, descending'))
        ->assertNoJavaScriptErrors();
});

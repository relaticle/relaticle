<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Models\Company;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\TablePreference;
use App\Web\Records\Controllers\RecordFilterOptionController;
use App\Web\Records\Controllers\RecordTableController;

mutates(RecordTableController::class, RecordFilterOptionController::class);

beforeEach(function (): void {
    $this->travelTo('2026-11-13 10:00:00');
    $this->owner = companiesOwner();
    $this->workspace = $this->owner->currentWorkspace;
    $this->names = ['Acme Robotics', 'Globex', 'Initech'];
    $this->companies = seedCompanies($this->owner, $this->names);
});

function openValue(string $field): string
{
    return 'internal:role=listbox[name=/^Value for '.preg_quote($field, '/').'/]';
}

function openOptions(string $field): string
{
    return "(() => [...document.querySelectorAll('[role=listbox]')].filter((list) => list.checkVisibility() && list.getAttribute('aria-label').startsWith(".json_encode("Value for {$field}").")).flatMap((list) => [...list.querySelectorAll('[role=option]')]).map((option) => option.innerText.trim()))()";
}

it('narrows companies with a number chip and writes the number with its separators', function (): void {
    $budget = companyAttribute($this->owner, 'budget', 'Budget', 'number');
    foreach (['Acme Robotics' => 100, 'Globex' => 1000, 'Initech' => 5000] as $name => $amount) {
        setCompanyAttribute($this->owner, $this->companies[$name], $budget, $amount);
    }

    addCompaniesChip(openCompaniesList($this->owner), 'Budget', 'greater than')
        ->assertAttribute(byPlaceholder('0'), 'type', 'number')
        ->type(byPlaceholder('0'), '1000')
        ->assertScript(companiesShownIn($this->names), ['Initech'])
        ->assertVisible(byRole('group', 'Budget greater than 1,000'))
        ->assertNoJavaScriptErrors();
});

it('lets a stored date chip change its condition, clears the value when the shape changes and reads a picked date in the viewer locale', function (): void {
    Company::factory()->recycle([$this->owner, $this->workspace])->create(['name' => 'Umbrella', 'created_at' => '2026-03-04 10:00:00']);
    $names = [...$this->names, 'Umbrella'];
    $view = companiesView($this->owner, 'Made today', ['filters' => companiesRules([['field' => 'created_at', 'condition' => 'is', 'value' => '@today']])]);

    openCompaniesList($this->owner, "?view={$view->getKey()}")
        ->assertVisible(byRole('group', 'Creation Date is today'))
        ->assertScript(companiesShownIn($names), $this->names)
        ->click(chipPart('Creation Date is today', 'condition'))
        ->click(inRole('listbox', 'Conditions for Creation Date', byRole('option', 'in the past')))
        ->assertVisible(inRole('group', 'Creation Date in the past', byRole('button', 'Select value')))
        ->assertValue(byRole('spinbutton', 'Amount'), '')
        ->assertScript(companiesShownIn($names), $names)
        ->click(chipPart('Creation Date in the past', 'condition'))
        ->click(inRole('listbox', 'Conditions for Creation Date', byRole('option', 'is')))
        ->assertVisible(byRole('dialog', 'Value for Creation Date is'))
        ->type('input[type=date]', '2026-03-04')
        ->assertVisible(byRole('group', 'Creation Date is Mar 4, 2026'))
        ->assertScript(companiesShownIn($names), ['Umbrella'])
        ->assertNoJavaScriptErrors();
});

it('drops an unfinished chip when another view with the same rules is opened', function (): void {
    $oldest = companiesView($this->owner, 'Oldest first', ['sort' => 'created_at:asc']);
    companiesView($this->owner, 'Newest first', ['sort' => 'created_at:desc']);

    addCompaniesChip(openCompaniesList($this->owner, "?view={$oldest->getKey()}"), 'Company', 'contains')
        ->assertVisible(byRole('group', 'Company contains'))
        ->click(byRole('button', 'Oldest first, switch view'))
        ->click(byRole('menuitem', 'Newest first'))
        ->assertVisible(byRole('button', 'Newest first, switch view'))
        ->assertScript(visibleNamesOf('group', 'Filters'), [])
        ->assertNoJavaScriptErrors();
});

it('narrows companies with a checklist and summarises the picks', function (): void {
    $pipeline = companyAttribute($this->owner, 'pipeline', 'Pipeline', 'select', ['Won', 'Lost', 'Open', 'Stalled']);
    $names = ['Deal Won', 'Deal Lost', 'Deal Open', 'Deal Stalled'];
    foreach (seedCompanies($this->owner, $names) as $name => $company) {
        setCompanyAttribute($this->owner, $company, $pipeline, companyAttributeOption($pipeline, str_replace('Deal ', '', $name)));
    }

    $option = fn (string $name): string => openValue('Pipeline is none of').' >> '.byRole('option', $name);

    addCompaniesChip(openCompaniesList($this->owner), 'Pipeline', 'is none of')
        ->assertMissing(byPlaceholder('Search options…'))
        ->click($option('Won'))
        ->assertVisible(byRole('group', 'Pipeline is none of Won'))
        ->assertScript(companiesShownIn($names), ['Deal Lost', 'Deal Open', 'Deal Stalled'])
        ->click($option('Lost'))
        ->click($option('Open'))
        ->assertVisible(byRole('group', 'Pipeline is none of Won, Lost +1'))
        ->assertScript(companiesShownIn($names), ['Deal Stalled'])
        ->click($option('Stalled'))
        ->assertVisible(byRole('group', 'Pipeline is none of Won, Lost +2'))
        ->assertScript(companiesShownIn($names), [])
        ->assertNoJavaScriptErrors();
});

it('lists a long choice with a search field and keeps the checked option on top while searching', function (): void {
    companyAttribute($this->owner, 'tier', 'Tier', 'select', array_map(static fn (int $number): string => "Tier {$number}", range(1, 10)));

    addCompaniesChip(openCompaniesList($this->owner), 'Tier', 'is any of')
        ->click(openValue('Tier is any of').' >> '.byRole('option', 'Tier 7'))
        ->type(byPlaceholder('Search options…'), 'Tier 2')
        ->assertScript(openOptions('Tier is any of'), ['Tier 7', 'Tier 2'])
        ->assertNoJavaScriptErrors();
});

it('works the checklist with the keyboard alone', function (): void {
    companyAttribute($this->owner, 'tier', 'Tier', 'select', array_map(static fn (int $number): string => "Tier {$number}", range(1, 10)));
    $option = fn (string $name): string => openValue('Tier is any of').' >> '.byRole('option', $name);

    addCompaniesChip(openCompaniesList($this->owner), 'Tier', 'is any of')
        ->assertScript(focusedName(), 'Search options…')
        ->keys(byPlaceholder('Search options…'), 'ArrowDown')
        ->assertScript(focusedName(), 'Tier 1')
        ->keys($option('Tier 1'), 'Space')
        ->assertAttribute($option('Tier 1'), 'aria-selected', 'true')
        ->assertScript(focusedName(), 'Tier 1')
        ->keys($option('Tier 1'), 'ArrowDown')
        ->assertScript(focusedName(), 'Tier 2')
        ->keys($option('Tier 2'), 'Enter')
        ->assertAttribute($option('Tier 2'), 'aria-selected', 'true')
        ->assertVisible(byRole('group', 'Tier is any of Tier 1, Tier 2'))
        ->keys($option('Tier 2'), 'Escape')
        ->assertMissing(byPlaceholder('Search options…'))
        ->assertScript('document.activeElement.matches("[data-filter-segment=value]")', true)
        ->assertNoJavaScriptErrors();
});

it('narrows by creator with the viewer listed once and first as me, with their photo, and a teammate after them', function (): void {
    $teammate = companiesMember($this->owner, WorkspaceRole::Member, 'Priya Shah', 'priya.shah@example.com');
    foreach (['Mine' => $this->owner, 'Also mine' => $this->owner, 'Hers' => $teammate] as $name => $creator) {
        Opportunity::factory()->recycle([$this->owner, $this->workspace])->create(['name' => "Renewal {$name}", 'creator_id' => $creator->getKey()]);
    }
    $names = ['Renewal Also mine', 'Renewal Hers', 'Renewal Mine'];
    $creator = 'Created By is any of';
    $me = openValue($creator).' >> '.byRole('option', 'Avery Owner (me)');

    addCompaniesChip(openOn($this->owner, $this->workspace, 'opportunities?view=all'), 'Created By', 'is any of')
        ->assertScript(openOptions($creator), ['Avery Owner (me)', 'Priya Shah'])
        ->assertVisible("{$me} >> [data-filter-mark] >> img")
        ->assertAttribute("{$me} >> [data-filter-mark] >> img", 'alt', '')
        ->type(byPlaceholder('Search options…'), 'Avery')
        ->wait(1)
        ->assertScript(openOptions($creator), ['Avery Owner (me)'])
        ->click($me)
        ->assertVisible(byRole('group', "{$creator} Avery Owner (me)"))
        ->assertScript(companiesShownIn($names), ['Renewal Also mine', 'Renewal Mine'])
        ->type(byPlaceholder('Search options…'), '')
        ->click(openValue($creator).' >> '.byRole('option', 'Priya Shah'))
        ->assertVisible(byRole('group', "{$creator} Avery Owner (me), Priya Shah"))
        ->assertScript(companiesShownIn($names), $names)
        ->assertNoJavaScriptErrors();
});

it('searches the workspace as the member types a company beyond the first page and keeps the pick listed', function (): void {
    seedCompanies($this->owner, array_map(static fn (int $number): string => sprintf('Filler %02d', $number), range(1, 22)));
    foreach ($this->companies as $name => $company) {
        People::factory()->recycle([$this->owner, $this->workspace])->create(['name' => "Person of {$name}", 'company_id' => $company->getKey()]);
    }
    $people = array_map(static fn (string $name): string => "Person of {$name}", $this->names);
    $option = fn (string $name): string => openValue('Company is any of').' >> '.byRole('option', $name);

    addCompaniesChip(openOn($this->owner, $this->workspace, 'people'), 'Company', 'is any of')
        ->assertVisible($option('Acme Robotics'))
        ->assertMissing($option('Globex'))
        ->type(byPlaceholder('Search options…'), 'glo')
        ->assertVisible($option('Globex'))
        ->assertMissing($option('Acme Robotics'))
        ->click($option('Globex'))
        ->assertVisible(byRole('group', 'Company is any of Globex'))
        ->assertScript(companiesShownIn($people), ['Person of Globex'])
        ->type(byPlaceholder('Search options…'), 'zzqx')
        ->wait(0.5)
        ->assertScript(openOptions('Company is any of'), ['Globex'])
        ->assertAttribute($option('Globex'), 'aria-selected', 'true')
        ->assertNoJavaScriptErrors();
});

it('never shows one chip lookup results in another chip list', function (): void {
    $creator = 'Created By is any of Avery Owner (me)';
    $page = addCompaniesChip(openOn($this->owner, $this->workspace, 'people'), 'Created By', 'is any of')
        ->click(openValue('Created By is any of').' >> '.byRole('option', 'Avery Owner (me)'))
        ->keys(byPlaceholder('Search options…'), 'Escape')
        ->assertMissing(byPlaceholder('Search options…'));

    addCompaniesChip($page, 'Company', 'is any of')
        ->type(byPlaceholder('Search options…'), 'glo')
        ->click(chipPart($creator, 'value'))
        ->assertVisible(byRole('listbox', "Value for {$creator}"))
        ->wait(1.2)
        ->assertScript(openOptions($creator), ['Avery Owner (me)'])
        ->assertNoJavaScriptErrors();
});

it('picks tags from a tags chip and narrows the list', function (): void {
    $labels = companyAttribute($this->owner, 'labels', 'Labels', 'tags-input');
    setCompanyAttribute($this->owner, $this->companies['Acme Robotics'], $labels, ['vip', 'lead']);
    setCompanyAttribute($this->owner, $this->companies['Globex'], $labels, ['vip']);

    addCompaniesChip(openCompaniesList($this->owner), 'Labels', 'has any of')
        ->click(openValue('Labels has any of').' >> '.byRole('option', 'lead'))
        ->assertScript(companiesShownIn($this->names), ['Acme Robotics'])
        ->click(openValue('Labels has any of').' >> '.byRole('option', 'vip'))
        ->assertVisible(byRole('group', 'Labels has any of lead, vip'))
        ->assertScript(companiesShownIn($this->names), ['Acme Robotics', 'Globex'])
        ->assertNoJavaScriptErrors();
});

it('keeps a period chip unfinished until its amount fits the unit and reads it the same after a reload of its view', function (): void {
    $renewal = companyAttribute($this->owner, 'renewal', 'Renewal', 'date');
    setCompanyAttribute($this->owner, $this->companies['Acme Robotics'], $renewal, now()->addDays(10)->toDateString());
    setCompanyAttribute($this->owner, $this->companies['Globex'], $renewal, now()->addDays(90)->toDateString());
    $view = companiesView($this->owner, 'Renewals');
    $amount = byRole('spinbutton', 'Amount');
    $unfinished = inRole('group', 'Renewal in the next', byRole('button', 'Select value'));

    $page = addCompaniesChip(openCompaniesList($this->owner, "?view={$view->getKey()}"), 'Renewal', 'in the next')
        ->assertAttribute($amount, 'placeholder', '1')
        ->assertVisible(byRole('combobox', 'Unit'))
        ->assertSee('Stays relative when this view is saved.')
        ->type($amount, '0')
        ->assertVisible($unfinished)
        ->type($amount, '4000')
        ->assertVisible($unfinished)
        ->assertScript(companiesShownIn($this->names), $this->names)
        ->type($amount, '30')
        ->assertVisible(byRole('group', 'Renewal in the next 30 days'))
        ->assertScript(companiesShownIn($this->names), ['Acme Robotics'])
        ->assertMissing(byRole('button', 'Save'))
        ->assertMissing(byRole('button', 'Discard changes'));

    $value = fn (): mixed => data_get($view->refresh()->state->filters, 'conditions.rules.0.value');
    waitForDatabase($page, fn (): bool => $value() !== null);
    expect($value())->toEqual(['amount' => 30, 'unit' => 'days']);

    TablePreference::query()->withoutGlobalScopes()->delete();

    $page->navigate("/app/{$this->workspace->slug}/companies?view={$view->getKey()}")
        ->assertVisible(byRole('button', 'Renewals, switch view'))
        ->assertVisible(byRole('group', 'Renewal in the next 30 days'))
        ->assertScript(companiesShownIn($this->names), ['Acme Robotics'])
        ->assertNoJavaScriptErrors();
});

it('takes only a whole number of days from one for opportunities without activity', function (): void {
    $value = byRole('dialog', 'Value for No activity for at least').' >> input';

    addCompaniesChip(openOn($this->owner, $this->workspace, 'opportunities?view=all'), 'No activity for', 'at least')
        ->type($value, '0')
        ->wait(1)
        ->assertVisible(inRole('group', 'No activity for at least', byRole('button', 'Select value')))
        ->assertAttribute($value, 'type', 'number')
        ->type($value, '30')
        ->assertVisible(byRole('group', 'No activity for at least 30 days'))
        ->assertNoJavaScriptErrors();
});

it('adds a deleted records chip last in the field list and switches it between included and only', function (): void {
    Company::factory()->recycle([$this->owner, $this->workspace])->create(['name' => 'Umbrella'])->delete();
    $names = [...$this->names, 'Umbrella'];

    openCompaniesList($this->owner)
        ->assertScript(companiesShownIn($names), $this->names)
        ->click(byRole('button', 'Add filter'))
        ->assertScript(visibleNamesOf('option', 'Add filter').'.at(-1)', 'Deleted records')
        ->click(inRole('listbox', 'Add filter', byRole('option', 'Deleted records')))
        ->assertVisible(byRole('group', 'Deleted records, included'))
        ->assertScript(companiesShownIn($names), $names)
        ->click(inRole('menu', 'Deleted records', byRole('menuitemradio', 'only')))
        ->assertVisible(byRole('group', 'Deleted records, only'))
        ->assertScript(companiesShownIn($names), ['Umbrella'])
        ->click(byRole('button', 'Add filter'))
        ->assertVisible(inRole('listbox', 'Add filter', byRole('option', 'Company')))
        ->assertMissing(inRole('listbox', 'Add filter', byRole('option', 'Deleted records')))
        ->keys(byPlaceholder('Filter by…'), 'Escape')
        ->click(byRole('button', 'Remove deleted records'))
        ->assertMissing(byRole('group', 'Deleted records, only'))
        ->assertScript(companiesShownIn($names), $this->names)
        ->assertNoJavaScriptErrors();
});

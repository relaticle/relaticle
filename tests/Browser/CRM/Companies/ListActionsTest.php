<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Models\Company;
use App\Models\CustomAttributeValue;
use App\Web\Records\Controllers\RecordPageController;
use App\Web\Records\Controllers\RecordPreviewController;
use App\Web\Records\Controllers\RecordValueController;

mutates(RecordPageController::class, RecordPreviewController::class, RecordValueController::class);

beforeEach(function (): void {
    $this->travelTo('2026-11-13 10:00:00');
    $this->owner = companiesOwner();
    $this->names = ['Acme Robotics', 'Globex', 'Initech'];
    $this->companies = [];

    foreach ($this->names as $daysAgo => $name) {
        $this->companies[$name] = Company::factory()->recycle([$this->owner, $this->owner->currentWorkspace])->create(['name' => $name, 'created_at' => now()->subDays($daysAgo)]);
    }
});

it('creates companies one after another, stays on the list and keeps the filter', function (): void {
    $query = companiesFilterQuery(companiesRules([['field' => 'name', 'condition' => 'contains', 'value' => 'umb']]));
    $name = inRole('dialog', 'Create Company', 'internal:role=textbox >> nth=0');

    openCompaniesList($this->owner, $query)
        ->click(byRole('button', 'New company'))
        ->type($name, 'Umbrella')
        ->click(inRole('dialog', 'Create Company', byRole('button', 'Create & create another')))
        ->assertSee('Created')
        ->assertValue($name, '')
        ->type($name, 'Lumber')
        ->click(inRole('dialog', 'Create Company', byRole('button', 'Create')))
        ->assertMissing(inRole('dialog', 'Create Company', byRole('heading', 'Create Company')))
        ->assertScript(companiesShownIn(['Umbrella', 'Lumber', 'Globex']), ['Lumber', 'Umbrella'])
        ->assertScript(queryValue('filters[conditions][rules][0][value]'), 'umb')
        ->assertNoJavaScriptErrors();

    expect(Company::query()->withoutGlobalScopes()->whereIn('name', ['Umbrella', 'Lumber'])->pluck('account_owner_id')->all())->toBe([$this->owner->getKey(), $this->owner->getKey()]);
});

it('opens the create form from the address and drops it from the address when it closes', function (): void {
    openCompaniesList($this->owner, '?action=create')
        ->assertVisible(inRole('dialog', 'Create Company', byRole('heading', 'Create Company')))
        ->click(inRole('dialog', 'Create Company', byRole('button', 'Cancel')))
        ->assertMissing(inRole('dialog', 'Create Company', byRole('heading', 'Create Company')))
        ->assertScript(queryValue('action'), null)
        ->assertNoJavaScriptErrors();
});

it('opens the export from the link Rela gives and drops it from the address', function (): void {
    openCompaniesList($this->owner, '?action=export')
        ->assertVisible(inRole('dialog', 'Export Companies', byRole('button', 'Export')))
        ->assertScript(queryValue('action'), null)
        ->assertNoJavaScriptErrors();
});

it('previews a row over the list, steps through the filtered rows and swaps to another row', function (): void {
    $query = companiesFilterQuery(companiesRules([['field' => 'name', 'condition' => 'contains', 'value' => 'e']]));

    $page = openCompaniesList($this->owner, $query)
        ->hover(companyListRow('Acme Robotics', 'internal:text="Acme Robotics"s'))
        ->click(companyListRow('Acme Robotics', byRole('button', 'Open preview')))
        ->assertVisible(inRole('dialog', 'Acme Robotics', byRole('button', 'Next record')))
        ->assertSee('1 of 3 in Companies')
        ->assertDisabled(byRole('button', 'Previous record'))
        ->click(byRole('button', 'Next record'))
        ->assertVisible(inRole('dialog', 'Globex', byRole('button', 'Next record')))
        ->assertSee('2 of 3 in Companies')
        ->hover(companyListRow('Acme Robotics', 'internal:text="Acme Robotics"s'))
        ->click(companyListRow('Acme Robotics', byRole('button', 'Open preview')))
        ->assertVisible(inRole('dialog', 'Acme Robotics', byRole('button', 'Next record')))
        ->assertMissing(inRole('dialog', 'Globex', byRole('button', 'Next record')));

    $page->keys(byRole('dialog', 'Acme Robotics'), 'Escape')
        ->assertMissing(inRole('dialog', 'Acme Robotics', byRole('button', 'Next record')))
        ->assertScript(companiesShownIn($this->names), $this->names)
        ->assertScript(queryValue('filters[conditions][rules][0][value]'), 'e')
        ->assertNoJavaScriptErrors();
});

it('ticks a range with shift, deletes the ticked rows and restores one from the deleted list', function (): void {
    $box = static fn (string $name): string => companyListRow($name, 'internal:role=checkbox');
    $bar = static fn (string $button): string => inRole('toolbar', 'Actions for the selected records', byRole('button', $button));

    $page = openCompaniesList($this->owner)
        ->assertMissing(byRole('toolbar', 'Actions for the selected records'))
        ->click($box('Globex'))
        ->assertVisible($bar('1 selected. Clear selection'));

    $page->page()->locator($box('Initech'))->click(['modifiers' => ['Shift']]);

    $page->assertVisible($bar('2 selected. Clear selection'))
        ->click($bar('More'))
        ->click(byRole('menuitem', 'Delete selected'))
        ->click(inRole('alertdialog', 'Delete selected Companies', byRole('button', 'Delete')))
        ->assertScript(companiesShownIn($this->names), ['Acme Robotics'])
        ->assertMissing(byRole('toolbar', 'Actions for the selected records'))
        ->click(byRole('button', 'Add filter'))
        ->click(inRole('listbox', 'Add filter', byRole('option', 'Deleted records')))
        ->assertScript(companiesShownIn($this->names), $this->names)
        ->click($box('Globex'))
        ->click($bar('Restore selected'))
        ->click(inRole('alertdialog', 'Restore selected Companies', byRole('button', 'Restore')))
        ->assertMissing(byRole('toolbar', 'Actions for the selected records'))
        ->assertNoJavaScriptErrors();

    expect(Company::query()->withoutGlobalScopes()->whereNotNull('deleted_at')->pluck('name')->all())->toBe(['Initech']);
});

it('offers a viewer no tick box and no way to change a value', function (): void {
    $region = companyAttribute($this->owner, 'region', 'Region', 'text');
    setCompanyAttribute($this->owner, $this->companies['Globex'], $region, 'North');
    $viewer = companiesMember($this->owner, WorkspaceRole::Viewer, 'Vera Viewer', 'vera.viewer@example.com');

    openCompaniesList($viewer)
        ->rightClick('internal:text="North"s')
        ->assertVisible(byRole('menuitem', 'Copy'))
        ->assertDisabled(byRole('menuitem', 'Paste'))
        ->assertDisabled(byRole('menuitem', 'Clear value'))
        ->assertScript('document.querySelectorAll("table input[type=checkbox]").length', 0)
        ->assertNoJavaScriptErrors();
});

it('shows the history of a value and clears it from the value menu', function (): void {
    $region = companyAttribute($this->owner, 'region', 'Region', 'text');
    setCompanyAttribute($this->owner, $this->companies['Globex'], $region, 'North');

    $page = openCompaniesList($this->owner)
        ->rightClick('internal:text="North"s')
        ->click(byRole('menuitem', 'View edit history'))
        ->assertSee('Edit history')
        ->assertSee('Updated: North');

    $page->keys(byRole('dialog', 'Edit history'), 'Escape')
        ->assertDontSee('Edit history')
        ->rightClick('internal:text="North"s')
        ->click(byRole('menuitem', 'Clear value'))
        ->assertDontSee('North')
        ->assertScript(companiesShownIn($this->names), $this->names)
        ->assertNoJavaScriptErrors();

    expect(CustomAttributeValue::query()->withoutGlobalScopes()->whereBelongsTo($region, 'customAttribute')->value('string_value'))->toBeNull();
});

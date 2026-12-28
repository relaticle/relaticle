<?php

declare(strict_types=1);

use App\Enums\CrmEntity;
use App\Enums\SavedViewType;
use App\Enums\WorkspaceRole;
use App\Filament\Concerns\HasViewSwitcher;
use App\Filament\Tables\Concerns\HasSavedViews;
use App\Models\SavedView;
use App\Models\TablePreference;

mutates(HasViewSwitcher::class, HasSavedViews::class);

beforeEach(function (): void {
    $this->travelTo('2026-11-13 10:00:00');
    $this->owner = companiesOwner();
    $this->names = ['Acme Robotics', 'Globex', 'Initech'];
    seedCompanies($this->owner, $this->names);
    $this->slug = $this->owner->currentWorkspace->slug;
});

it('opens the switcher with an empty focused search and only the member own company table views', function (): void {
    companiesView($this->owner, 'Hot leads');
    SavedView::factory()->for($this->owner)->for($this->owner->currentWorkspace)->create(['name' => 'Open pipeline', 'entity' => CrmEntity::Opportunity]);
    SavedView::factory()->for($this->owner)->for($this->owner->currentWorkspace)->create(['name' => 'Company board', 'type' => SavedViewType::Board]);
    $mina = companiesMember($this->owner, WorkspaceRole::Member, 'Mina Member', 'mina.member@example.com');
    companiesView($mina, 'Mina view');

    $page = openCompaniesList($this->owner)
        ->click(byRole('button', 'All companies, switch view'))
        ->assertScript(focusedName(), 'Search views…')
        ->assertScript(visibleMenus(), [['All companies', 'Hot leads', 'Create new view']]);

    expect($page->page()->locator(byRole('menuitem', 'All companies'))->getAttribute('aria-current'))->not->toBeIn([null, 'false'])
        ->and($page->page()->locator(byRole('menuitem', 'Hot leads'))->getAttribute('aria-current'))->toBeIn([null, 'false']);

    $page->type(byPlaceholder('Search views…'), 'zzz')
        ->assertSee('No view matches your search')
        ->type(byPlaceholder('Search views…'), 'HOT')
        ->assertScript(visibleMenus(), [['Hot leads', 'Create new view']]);

    $page->keys(byPlaceholder('Search views…'), 'Escape')
        ->assertMissing(byPlaceholder('Search views…'))
        ->click(byRole('button', 'All companies, switch view'))
        ->assertScript(focusedName(), 'Search views…')
        ->assertValue(byPlaceholder('Search views…'), '')
        ->assertScript(visibleMenus(), [['All companies', 'Hot leads', 'Create new view']])
        ->assertNoJavaScriptErrors();
});

it('orders the views by creation, moves them from the row menu or by dragging, and locks moves while searching', function (): void {
    $this->travelTo('2026-11-01 10:00:00');
    $zulu = companiesView($this->owner, 'Zulu');
    $this->travelTo('2026-11-05 10:00:00');
    $alpha = companiesView($this->owner, 'Alpha');
    $this->travelTo('2026-11-13 10:00:00');

    $preference = fn (): ?TablePreference => TablePreference::query()->withoutGlobalScopes()->whereBelongsTo($this->owner)->first();

    $page = openCompaniesList($this->owner)
        ->click(byRole('button', 'All companies, switch view'))
        ->assertScript(visibleMenus(), [['All companies', 'Zulu', 'Alpha', 'Create new view']])
        ->hover(byRole('menuitem', 'Alpha'))
        ->click(byRole('button', 'Actions for Alpha'))
        ->assertVisible('internal:role=menuitem[name="Move down"s][disabled=true]')
        ->click('internal:role=menuitem[name="Move up"s][disabled=false]')
        ->assertScript(visibleMenus(), [['All companies', 'Alpha', 'Zulu', 'Create new view']]);

    waitForDatabase($page, fn (): bool => $preference()?->view_order === ['list', $alpha->getKey(), $zulu->getKey()]);

    expect($preference()?->view_order)->toBe(['list', $alpha->getKey(), $zulu->getKey()]);

    $page->hover(byRole('menuitem', 'All companies'))
        ->click(byRole('button', 'Actions for All companies'))
        ->assertScript(visibleMenus(), [['All companies', 'Alpha', 'Zulu', 'Create new view'], ['Move up', 'Move down']])
        ->assertVisible('internal:role=menuitem[name="Move up"s][disabled=true]')
        ->click(byRole('button', 'Actions for All companies'))
        ->type(byPlaceholder('Search views…'), 'zulu')
        ->hover(byRole('menuitem', 'Zulu'))
        ->click(byRole('button', 'Actions for Zulu'))
        ->assertVisible('internal:role=menuitem[name="Move up"s][disabled=true]')
        ->assertVisible('internal:role=menuitem[name="Move down"s][disabled=true]')
        ->click(byRole('button', 'Actions for Zulu'))
        ->type(byPlaceholder('Search views…'), '')
        ->drag(byRole('menuitem', 'Zulu'), byRole('menuitem', 'All companies'));

    waitForDatabase($page, fn (): bool => $preference()?->view_order === [$zulu->getKey(), 'list', $alpha->getKey()]);

    expect($preference()?->view_order)->toBe([$zulu->getKey(), 'list', $alpha->getKey()]);

    $page->assertScript(visibleMenus(), [['Zulu', 'All companies', 'Alpha', 'Create new view']])
        ->assertNoJavaScriptErrors();
});

it('opens the first entry of the member order on every plain visit', function (): void {
    $view = companiesView($this->owner, 'My accounts', ['filters' => companiesRules([['field' => 'name', 'condition' => 'contains', 'value' => 'glo']])]);
    rememberCompaniesTable($this->owner, [], ['view_order' => [$view->getKey(), 'list']]);

    openCompaniesList($this->owner)
        ->assertVisible(byRole('button', 'My accounts, switch view'))
        ->assertVisible(byRole('group', 'Company contains glo'))
        ->assertScript(companiesShownIn($this->names), ['Globex'])
        ->navigate("/app/{$this->slug}/companies?view=all")
        ->assertVisible(byRole('button', 'All companies, switch view'))
        ->assertScript(companiesShownIn($this->names), $this->names)
        ->navigate("/app/{$this->slug}/companies")
        ->assertVisible(byRole('button', 'My accounts, switch view'))
        ->assertScript(companiesShownIn($this->names), ['Globex'])
        ->assertNoJavaScriptErrors();
});

it('applies a view in place and brings back the member own table, also from the address', function (): void {
    rememberCompaniesTable($this->owner, ['sort' => 'name:asc']);
    $view = companiesView($this->owner, 'Newest names', [
        'sort' => 'name:desc',
        'filters' => companiesRules([['field' => 'name', 'condition' => 'contains', 'value' => 'o']]),
    ]);
    $stored = $view->state->hash();

    $page = openCompaniesList($this->owner)
        ->assertScript(companiesShownIn($this->names, inOrder: true), ['Acme Robotics', 'Globex', 'Initech'])
        ->click(byRole('button', 'All companies, switch view'))
        ->click(byRole('menuitem', 'Newest names'))
        ->assertVisible(byRole('button', 'Newest names, switch view'))
        ->assertVisible(byRole('group', 'Company contains o'))
        ->assertVisible(byRole('button', 'Sorted by Company, descending'))
        ->assertScript(companiesShownIn($this->names, inOrder: true), ['Globex', 'Acme Robotics'])
        ->click(byRole('button', 'Newest names, switch view'))
        ->click(byRole('menuitem', 'All companies'))
        ->assertVisible(byRole('button', 'All companies, switch view'))
        ->assertScript(visibleNamesOf('group', 'Filters'), [])
        ->assertVisible(byRole('button', 'Sorted by Company, ascending'))
        ->assertScript(companiesShownIn($this->names, inOrder: true), ['Acme Robotics', 'Globex', 'Initech']);

    expect($view->refresh()->state->hash())->toBe($stored);

    $page->navigate("/app/{$this->slug}/companies?view={$view->getKey()}")
        ->assertVisible(byRole('button', 'Newest names, switch view'))
        ->assertScript(companiesShownIn($this->names, inOrder: true), ['Globex', 'Acme Robotics'])
        ->assertScript(queryValue('view'), null)
        ->navigate("/app/{$this->slug}/companies?view=01kz0000000000000000000000")
        ->assertSee('That view is no longer available.')
        ->assertVisible(byRole('button', 'Newest names, switch view'))
        ->assertScript(companiesShownIn($this->names, inOrder: true), ['Globex', 'Acme Robotics'])
        ->assertNoJavaScriptErrors();
});

it('saves a change on an open view by itself and leaves views alone on the built-in list', function (): void {
    $view = companiesView($this->owner, 'Hot leads');

    $page = addCompaniesChip(openCompaniesList($this->owner, "?view={$view->getKey()}"), 'Company', 'contains')
        ->type(byPlaceholder('Type a value'), 'glo')
        ->assertScript(companiesShownIn($this->names), ['Globex'])
        ->assertMissing(byRole('button', 'Save'))
        ->assertMissing(byRole('button', 'Discard changes'));

    $rule = fn (): mixed => data_get($view->refresh()->state->filters, 'conditions.rules.0.value');
    waitForDatabase($page, fn (): bool => $rule() === 'glo');

    expect($rule())->toBe('glo');

    $page->click(byRole('button', 'Hot leads, switch view'))
        ->click(byRole('menuitem', 'All companies'))
        ->assertVisible(byRole('button', 'All companies, switch view'));

    addCompaniesChip($page, 'Company', 'contains')
        ->type(byPlaceholder('Type a value'), 'ini')
        ->assertScript(companiesShownIn($this->names), ['Initech'])
        ->assertNoJavaScriptErrors();

    expect($rule())->toBe('glo');
});

it('creates a view from what the table shows, also for a viewer, and refuses a used name', function (): void {
    $viewer = companiesMember($this->owner, WorkspaceRole::Viewer, 'Vera Viewer', 'vera.viewer@example.com');
    companiesView($viewer, 'Hot Leads');

    $page = openCompaniesList($viewer, companiesFilterQuery(companiesRules([['field' => 'name', 'condition' => 'contains', 'value' => 'glo']])))
        ->click(byRole('button', 'All companies, switch view'))
        ->click(byRole('menuitem', 'Create new view'))
        ->assertVisible(byRole('heading', 'Create view'))
        ->assertDontSee('View type')
        ->assertAttribute(byPlaceholder('Name this view'), 'maxlength', '255')
        ->click(inRole('dialog', 'Create view', byRole('button', 'Create view')))
        ->assertVisible(byRole('heading', 'Create view'))
        ->assertScript('document.querySelector(\'input[placeholder="Name this view"]\').validity.valueMissing', true)
        ->type(byPlaceholder('Name this view'), 'hot leads')
        ->click(inRole('dialog', 'Create view', byRole('button', 'Create view')))
        ->assertSee('You already have a view with this name.')
        ->type(byPlaceholder('Name this view'), 'Glo only')
        ->click(inRole('dialog', 'Create view', byRole('button', 'Create view')))
        ->assertSee('"Glo only" saved as a new view')
        ->assertVisible(byRole('button', 'Glo only, switch view'))
        ->assertNoJavaScriptErrors();

    $created = SavedView::query()->withoutGlobalScopes()->whereBelongsTo($viewer)->where('name', 'Glo only')->sole();

    expect(data_get($created->state->filters, 'conditions.rules.0.value'))->toBe('glo')
        ->and($created->state->widths)->toBe([]);
});

it('renames, duplicates and deletes a view from its row menu', function (): void {
    $view = companiesView($this->owner, 'Mine', ['filters' => companiesRules([['field' => 'name', 'condition' => 'contains', 'value' => 'glo']])]);

    $page = openCompaniesList($this->owner, "?view={$view->getKey()}")
        ->assertVisible(byRole('button', 'Mine, switch view'))
        ->click(byRole('button', 'Mine, switch view'))
        ->hover(byRole('menuitem', 'All companies'))
        ->click(byRole('button', 'Actions for All companies'))
        ->assertScript(visibleMenus(), [['All companies', 'Mine', 'Create new view'], ['Move up', 'Move down']])
        ->click(byRole('button', 'Actions for All companies'))
        ->hover(byRole('menuitem', 'Mine'))
        ->click(byRole('button', 'Actions for Mine'))
        ->assertScript(visibleMenus(), [['All companies', 'Mine', 'Create new view'], ['Move up', 'Move down', 'Rename', 'Duplicate', 'Delete view']])
        ->assertSee('Created on Nov 13, 2026')
        ->click(byRole('menuitem', 'Rename'))
        ->assertVisible(byRole('heading', 'Rename view'))
        ->assertValue(inRole('dialog', 'Rename view', 'internal:role=textbox'), 'Mine')
        ->type(inRole('dialog', 'Rename view', 'internal:role=textbox'), 'Ours')
        ->click(inRole('dialog', 'Rename view', byRole('button', 'Save')))
        ->assertSee('Renamed to "Ours"')
        ->assertVisible(byRole('button', 'Ours, switch view'))
        ->click(byRole('button', 'Ours, switch view'))
        ->hover(byRole('menuitem', 'Ours'))
        ->click(byRole('button', 'Actions for Ours'))
        ->click(byRole('menuitem', 'Duplicate'))
        ->assertSee('"Ours copy" created')
        ->assertVisible(byRole('button', 'Ours, switch view'));

    expect(SavedView::query()->withoutGlobalScopes()->whereBelongsTo($this->owner)->pluck('name')->sort()->values()->all())->toBe(['Ours', 'Ours copy']);

    $page->navigate("/app/{$this->slug}/companies?view={$view->getKey()}")
        ->click(byRole('button', 'Ours, switch view'))
        ->hover(byRole('menuitem', 'Ours'))
        ->click(byRole('button', 'Actions for Ours'))
        ->click(byRole('menuitem', 'Delete view'))
        ->assertVisible(byRole('heading', 'Delete "Ours"?'))
        ->assertSee('The view is removed. Your table keeps what it shows now.')
        ->click(byRole('button', 'Delete'))
        ->assertSee('"Ours" deleted')
        ->assertVisible(byRole('button', 'All companies, switch view'))
        ->assertVisible(byRole('group', 'Company contains glo'))
        ->assertScript(companiesShownIn($this->names), ['Globex'])
        ->assertNoJavaScriptErrors();

    expect(SavedView::query()->withoutGlobalScopes()->whereKey($view->getKey())->exists())->toBeFalse();
});

it('drops back to the built-in list when the open view was deleted in another tab', function (): void {
    $view = companiesView($this->owner, 'Hot leads', ['filters' => companiesRules([['field' => 'name', 'condition' => 'contains', 'value' => 'e']])]);

    $page = openCompaniesList($this->owner, "?view={$view->getKey()}")
        ->assertVisible(byRole('button', 'Hot leads, switch view'))
        ->assertScript(companiesShownIn($this->names), ['Acme Robotics', 'Globex', 'Initech']);

    $view->delete();

    addCompaniesChip($page, 'Company', 'contains')
        ->type(byPlaceholder('Type a value'), 'glo')
        ->assertSee('That view is no longer available.')
        ->assertVisible(byRole('button', 'All companies, switch view'))
        ->assertVisible(byRole('group', 'Company contains e'))
        ->assertNoJavaScriptErrors();
});

it('remembers the member table without writing on open and lets the address win', function (): void {
    $page = openCompaniesList($this->owner)
        ->assertScript(companiesShownIn($this->names), $this->names)
        ->wait(1);

    expect(TablePreference::query()->withoutGlobalScopes()->whereBelongsTo($this->owner)->exists())->toBeFalse();

    rememberCompaniesTable($this->owner, ['filters' => companiesRules([['field' => 'name', 'condition' => 'contains', 'value' => 'glo']])]);

    $page->navigate("/app/{$this->slug}/companies")
        ->assertVisible(byRole('group', 'Company contains glo'))
        ->assertScript(companiesShownIn($this->names), ['Globex'])
        ->navigate("/app/{$this->slug}/companies".companiesFilterQuery(companiesRules([['field' => 'name', 'condition' => 'contains', 'value' => 'ini']])))
        ->assertVisible(byRole('group', 'Company contains ini'))
        ->assertMissing(byRole('group', 'Company contains glo'))
        ->assertScript(companiesShownIn($this->names), ['Initech'])
        ->assertNoJavaScriptErrors();
});

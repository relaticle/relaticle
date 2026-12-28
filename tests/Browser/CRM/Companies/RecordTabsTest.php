<?php

declare(strict_types=1);

use App\Filament\Concerns\HasRecordPageLayout;
use App\Filament\Resources\CompanyResource\RelationManagers\NotesRelationManager;
use App\Filament\Resources\CompanyResource\RelationManagers\PeopleRelationManager;
use App\Filament\Resources\CompanyResource\RelationManagers\TasksRelationManager;
use App\Models\Note;
use App\Models\People;
use App\Models\Task;
use App\Support\ActivityLog\RequestActivityBatch;

mutates(HasRecordPageLayout::class, PeopleRelationManager::class, TasksRelationManager::class, NotesRelationManager::class);

beforeEach(function (): void {
    $this->travelTo('2026-11-13 10:00:00');
    $this->owner = companiesOwner();
    $this->company = seedCompanies($this->owner, ['Northwind Traders'])['Northwind Traders'];
    $this->slug = $this->owner->currentWorkspace->slug;
});

function timelineGroups(): string
{
    return '(() => [...new Set([...document.querySelectorAll("[role=tabpanel] button")].filter((button) => button.checkVisibility()).map((button) => (button.getAttribute("aria-label") || button.innerText).trim()).filter((name) => /^(This week|Last week|Week of )/.test(name)))])()';
}

function tabRows(string $table): string
{
    return '(() => [...[...document.querySelectorAll("table")].find((table) => table.checkVisibility() && table.getAttribute("aria-label") === '.json_encode($table).')?.querySelectorAll("tbody tr") ?? []].filter((row) => row.checkVisibility()).map((row) => row.innerText.trim().replace(/\s+/g, " ")))()';
}

it('lists the tabs in order with their counts and keeps the open tab in the address', function (): void {
    People::factory()->recycle([$this->owner, $this->owner->currentWorkspace])->create(['name' => 'Pat Person', 'company_id' => $this->company->getKey()]);
    People::factory()->recycle([$this->owner, $this->owner->currentWorkspace])->create(['name' => 'Rae Person', 'company_id' => $this->company->getKey()]);
    companyTask($this->owner, $this->company, 'Kickoff call', now()->subDay(), done: true);

    $page = openCompanyRecord($this->owner, $this->company)
        ->assertScript(visibleTabs(), ['Overview', 'Activity', 'People 2', 'Tasks 1', 'Notes', 'Emails', 'Meetings'])
        ->assertAttribute(byRole('tab', 'Overview'), 'aria-selected', 'true')
        ->assertScript(queryValue('relation'), null)
        ->click(byRole('tab', 'People 2'))
        ->assertAttribute(byRole('tab', 'People 2'), 'aria-selected', 'true')
        ->assertScript(queryValue('relation'), '1')
        ->assertScript(tabRows('People').'.length', 2)
        ->refresh()
        ->assertAttribute(byRole('tab', 'People 2'), 'aria-selected', 'true')
        ->assertScript(tabRows('People').'.length', 2)
        ->click(byRole('tab', 'Emails'))
        ->assertScript(queryValue('relation'), '4')
        ->assertVisible(byRole('link', 'Connect Google account'))
        ->click(byRole('tab', 'Meetings'))
        ->assertScript(queryValue('relation'), '5')
        ->assertVisible(byRole('heading', 'No meetings'))
        ->click(byRole('tab', 'Overview'))
        ->assertScript(queryValue('relation'), null)
        ->assertNoJavaScriptErrors();
});

it('groups the timeline by week and opens a change with the old and the new value', function (): void {
    $this->travelTo('2026-11-04 09:00:00');
    $company = seedCompanies($this->owner, ['Contoso Labs'])['Contoso Labs'];
    companyNote($this->owner, $company, 'Kickoff notes');
    $this->travelTo('2026-11-13 10:00:00');
    app()->forgetInstance(RequestActivityBatch::class);
    $dialog = 'Edit Contoso Labs';
    $entry = tabPanel('Activity', 'internal:role=button[name=/changed/i]');

    $page = openCompanyRecord($this->owner, $company)
        ->click(byRole('button', 'Edit'))
        ->type(inRole('dialog', $dialog, 'internal:role=textbox >> nth=0'), 'Contoso Group')
        ->click(inRole('dialog', $dialog, byRole('button', 'Save changes')))
        ->assertSee('Saved')
        ->click(byRole('tab', 'Activity'))
        ->assertScript(queryValue('relation'), '0')
        ->assertScript(timelineGroups(), ['This week', 'Last week'])
        ->assertAttribute($entry, 'aria-expanded', 'false')
        ->assertDontSee('Contoso Labs')
        ->click($entry)
        ->assertAttribute($entry, 'aria-expanded', 'true')
        ->assertScript(struckThrough('Contoso Labs'), true)
        ->assertScript(struckThrough('Contoso Group'), false)
        ->assertSeeIn($entry, 'Contoso Group')
        ->keys($entry, 'Enter')
        ->assertAttribute($entry, 'aria-expanded', 'false')
        ->assertSee('Kickoff notes')
        ->click(tabPanel('Activity', byRole('button', 'Last week')).' >> nth=0')
        ->assertDontSee('Kickoff notes')
        ->assertNoJavaScriptErrors();
});

it('creates a person from the People tab and opens the person from the row', function (): void {
    $dialog = 'Create Person';

    $page = openCompanyRecord($this->owner, $this->company, '?relation=1')
        ->assertSee('No people')
        ->click(tabPanel('People', byRole('button', 'New person')))
        ->assertVisible(inRole('dialog', $dialog, byRole('heading', $dialog)))
        ->type(inRole('dialog', $dialog, 'internal:role=textbox >> nth=0'), 'Pat Person')
        ->click(inRole('dialog', $dialog, byRole('button', 'Create')))
        ->assertSee('Created')
        ->assertScript(tabRows('People'), ['Pat Person'])
        ->assertVisible(byRole('tab', 'People 1'));

    $person = People::query()->withoutGlobalScopes()->where('name', 'Pat Person')->sole();

    expect($person->company_id)->toBe($this->company->getKey());

    $page->click(inRole('table', 'People', 'internal:text="Pat Person"s'))
        ->assertPathIs("/app/{$this->slug}/people/{$person->getKey()}")
        ->assertNoJavaScriptErrors();
});

it('creates, attaches and detaches tasks from the Tasks tab', function (): void {
    companyTask($this->owner, $this->company, 'Book the demo', now()->addDay());
    $loose = Task::factory()->recycle([$this->owner, $this->owner->currentWorkspace])->create(['title' => 'Loose task', 'creator_id' => $this->owner->getKey()]);
    $other = seedCompanies($this->owner, ['Contoso Labs'])['Contoso Labs'];
    $other->tasks()->attach($loose);

    openCompanyRecord($this->owner, $this->company, '?relation=2')
        ->assertScript(tabRows('Tasks'), ['Book the demo Nov 14, 2026 10:00'])
        ->click(tabPanel('Tasks', byRole('button', 'New task')))
        ->type(inRole('dialog', 'Create Task', 'internal:role=textbox >> nth=0'), 'Send the proposal')
        ->click(inRole('dialog', 'Create Task', byRole('button', 'Create')))
        ->assertVisible(byRole('tab', 'Tasks 2'))
        ->assertScript(tabRows('Tasks').'.length', 2)
        ->click(tabPanel('Tasks', byRole('button', 'Attach')))
        ->click(inRole('dialog', 'Attach Task', byRole('button', 'Record')))
        ->type(inRole('dialog', 'Attach Task', byRole('combobox', 'Record: Search')), 'task')
        ->assertScript(visibleNamesOf('option', 'Record'), ['Loose task'])
        ->click(inRole('listbox', 'Record', byRole('option', 'Loose task')))
        ->click(inRole('dialog', 'Attach Task', byRole('button', 'Attach')))
        ->assertSee('Attached')
        ->assertVisible(byRole('tab', 'Tasks 3'))
        ->click(companyListRow('Book the demo', byRole('button', 'Actions')))
        ->assertScript(visibleMenus(), [['Copy task URL', 'Copy task ID', 'Edit', 'Detach', 'Delete record']])
        ->click(byRole('menuitem', 'Detach'))
        ->click(inRole('alertdialog', 'Detach Book the demo', byRole('button', 'Detach')))
        ->assertSee('Detached')
        ->assertVisible(byRole('tab', 'Tasks 2'))
        ->assertScript('(() => '.tabRows('Tasks').'.some((row) => row.startsWith("Book the demo")))()', false)
        ->assertNoJavaScriptErrors();

    expect($this->company->tasks()->pluck('title')->sort()->values()->all())->toBe(['Loose task', 'Send the proposal'])
        ->and($other->tasks()->pluck('title')->all())->toBe(['Loose task'])
        ->and(Task::query()->withoutGlobalScopes()->where('title', 'Book the demo')->exists())->toBeTrue();
});

it('searches notes by title and creates a note from the Notes tab', function (): void {
    companyNote($this->owner, $this->company, 'Kickoff notes');
    companyNote($this->owner, $this->company, 'Pricing call');

    openCompanyRecord($this->owner, $this->company, '?relation=3')
        ->assertScript(tabRows('Notes').'.map((row) => row.split(" Nov")[0])', ['Kickoff notes', 'Pricing call'])
        ->type(tabPanel('Notes', byPlaceholder('Search')), 'pricing')
        ->assertScript(tabRows('Notes').'.map((row) => row.split(" Nov")[0])', ['Pricing call'])
        ->type(tabPanel('Notes', byPlaceholder('Search')), 'nothing like it')
        ->assertSee('No notes')
        ->type(tabPanel('Notes', byPlaceholder('Search')), '')
        ->click(tabPanel('Notes', byRole('button', 'New note')))
        ->type(inRole('dialog', 'Create Note', 'internal:role=textbox >> nth=0'), 'Renewal plan')
        ->click(inRole('dialog', 'Create Note', byRole('button', 'Create')))
        ->assertVisible(byRole('tab', 'Notes 3'))
        ->assertScript(tabRows('Notes').'.map((row) => row.split(" Nov")[0])', ['Kickoff notes', 'Pricing call', 'Renewal plan'])
        ->assertNoJavaScriptErrors();

    expect(Note::query()->withoutGlobalScopes()->where('title', 'Renewal plan')->sole()->companies()->pluck('companies.id')->all())->toBe([$this->company->getKey()]);
});

it('keeps the search of an open tab while the edit form opens and closes', function (): void {
    companyNote($this->owner, $this->company, 'Kickoff notes');
    companyNote($this->owner, $this->company, 'Pricing call');

    $page = openCompanyRecord($this->owner, $this->company, '?relation=3')
        ->type(tabPanel('Notes', byPlaceholder('Search')), 'pricing')
        ->assertScript(tabRows('Notes').'.map((row) => row.split(" Nov")[0])', ['Pricing call'])
        ->click(byRole('button', 'Edit'))
        ->assertVisible(inRole('dialog', 'Edit Northwind Traders', byRole('button', 'Save changes')))
        ->click(inRole('dialog', 'Edit Northwind Traders', byRole('button', 'Cancel')))
        ->assertMissing(byRole('dialog', 'Edit Northwind Traders'))
        ->wait(1)
        ->assertValue(tabPanel('Notes', byPlaceholder('Search')), 'pricing');

    $page->assertScript(tabRows('Notes').'.map((row) => row.split(" Nov")[0])', ['Pricing call'])
        ->assertNoJavaScriptErrors();
});

<?php

declare(strict_types=1);

use App\Filament\Components\Infolists\RecordOverview;
use App\Filament\Concerns\HasRecordPageLayout;

mutates(HasRecordPageLayout::class, RecordOverview::class);

beforeEach(function (): void {
    $this->travelTo('2026-11-13 10:00:00');
    $this->owner = companiesOwner();
    $this->company = seedCompanies($this->owner, ['Northwind Traders'])['Northwind Traders'];
    $this->slug = $this->owner->currentWorkspace->slug;
});

function overviewButton(string $name, int $index = 0): string
{
    return inRole('tabpanel', 'Overview', byRole('button', $name))." >> nth={$index}";
}

it('shows the six highlights with the next due task and lists open tasks and notes with their counts', function (): void {
    companyTask($this->owner, $this->company, 'Send the contract', now()->addDays(5));
    companyTask($this->owner, $this->company, 'Book the demo', now()->addDay());
    companyTask($this->owner, $this->company, 'Kickoff call', now()->subDay(), done: true);
    companyTask($this->owner, $this->company, 'Undated idea');
    companyNote($this->owner, $this->company, 'Kickoff notes');
    $empty = seedCompanies($this->owner, ['Quiet Corp'])['Quiet Corp'];

    $page = openCompanyRecord($this->owner, $this->company)
        ->assertScript(termsBetween('Highlights', 'Activity'), ['Account Owner', 'Domains', 'ICP', 'Next due task', 'Last interaction', 'LinkedIn'])
        ->assertScript(termValues('Next due task'), ['Book the demo Tomorrow'])
        ->assertScript(termValues('Last interaction'), ['No interaction yet'])
        ->assertScript(itemsUnder('Tasks 3'), ['Book the demo Tomorrow', 'Send the contract Nov 18', 'Undated idea'])
        ->assertScript(itemsUnder('Notes 1'), ['Kickoff notes 0 seconds ago'])
        ->assertScript(itemsUnder('Activity').'.length', 3)
        ->assertVisible(byRole('heading', 'Emails 0'));

    $page->navigate("/app/{$this->slug}/companies/{$empty->getKey()}")
        ->assertScript(termValues('Next due task'), ['No open tasks'])
        ->assertSee('No notes yet')
        ->assertSee('No emails yet')
        ->assertScript(itemsUnder('Tasks 0'), [])
        ->assertMissing(overviewButton('View all', 1))
        ->assertNoJavaScriptErrors();
});

it('opens the right tab from View all and writes it in the address', function (): void {
    companyTask($this->owner, $this->company, 'Kickoff call', now()->subDay(), done: true);
    companyNote($this->owner, $this->company, 'Kickoff notes');

    $page = openCompanyRecord($this->owner, $this->company)
        ->assertScript(itemsUnder('Tasks 0'), [])
        ->click(overviewButton('View all', 2))
        ->assertAttribute(byRole('tab', 'Tasks 1'), 'aria-selected', 'true')
        ->assertScript(queryValue('relation'), '2')
        ->assertVisible(inRole('table', 'Tasks', 'internal:text="Kickoff call"s'))
        ->click(byRole('tab', 'Overview'))
        ->click(overviewButton('View all', 1))
        ->assertAttribute(byRole('tab', 'Notes 1'), 'aria-selected', 'true')
        ->assertScript(queryValue('relation'), '3')
        ->click(byRole('tab', 'Overview'))
        ->click(overviewButton('View all', 0))
        ->assertAttribute(byRole('tab', 'Activity'), 'aria-selected', 'true')
        ->assertScript(queryValue('relation'), '0')
        ->assertNoJavaScriptErrors();
});

it('creates a note and a task from the plus buttons and reloads the lists and counts', function (): void {
    openCompanyRecord($this->owner, $this->company)
        ->assertSee('No notes yet')
        ->click(overviewButton('New note'))
        ->assertVisible(inRole('dialog', 'Create Note', byRole('heading', 'Create Note')))
        ->type(inRole('dialog', 'Create Note', 'internal:role=textbox >> nth=0'), 'Pricing call')
        ->click(inRole('dialog', 'Create Note', byRole('button', 'Create')))
        ->assertSee('Created')
        ->assertScript(itemsUnder('Notes 1'), ['Pricing call 0 seconds ago'])
        ->assertVisible(byRole('tab', 'Notes 1'))
        ->click(overviewButton('New task'))
        ->assertVisible(inRole('dialog', 'Create Task', byRole('heading', 'Create Task')))
        ->type(inRole('dialog', 'Create Task', 'internal:role=textbox >> nth=0'), 'Send the proposal')
        ->click(inRole('dialog', 'Create Task', byRole('button', 'Create')))
        ->assertScript(itemsUnder('Tasks 1'), ['Send the proposal'])
        ->assertVisible(byRole('tab', 'Tasks 1'))
        ->assertNoJavaScriptErrors();

    expect($this->company->notes()->pluck('title')->all())->toBe(['Pricing call'])
        ->and($this->company->tasks()->pluck('title')->all())->toBe(['Send the proposal']);
});

it('opens a task from the overview and shows the saved change on the page', function (): void {
    $task = companyTask($this->owner, $this->company, 'Book the demo', now()->addDay());
    $dialog = 'Edit Book the demo';

    openCompanyRecord($this->owner, $this->company)
        ->click(overviewButton('Book the demo Tomorrow', 1))
        ->assertVisible(inRole('dialog', $dialog, byRole('heading', $dialog)))
        ->assertValue(inRole('dialog', $dialog, 'internal:role=textbox >> nth=0'), 'Book the demo')
        ->type(inRole('dialog', $dialog, 'internal:role=textbox >> nth=0'), 'Book the live demo')
        ->click(inRole('dialog', $dialog, byRole('button', 'Save changes')))
        ->assertMissing(inRole('dialog', $dialog, byRole('heading', $dialog)))
        ->assertScript(itemsUnder('Tasks 1'), ['Book the live demo Tomorrow'])
        ->assertScript(termValues('Next due task'), ['Book the live demo Tomorrow'])
        ->assertScript(queryValue('task'), null)
        ->assertNoJavaScriptErrors();

    expect($task->refresh()->title)->toBe('Book the live demo');
});

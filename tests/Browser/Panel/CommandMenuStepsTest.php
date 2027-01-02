<?php

declare(strict_types=1);

use App\Livewire\App\CommandMenu;
use App\Models\Company;
use App\Models\Task;
use App\Models\User;
use App\Support\CurrentWorkspace;

mutates(CommandMenu::class);

const OPEN_FORM = '.fi-modal-open .fi-modal-window';
const PAGE_STAR = 'button:not(.fi-phone-bar-btn)[wire\\:click*="toggleFavorite"]';

beforeEach(function (): void {
    $this->withVite();

    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->ownedWorkspaces()->first();
    $this->google = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Google']);
    resolve(CurrentWorkspace::class)->within($this->workspace, fn (): bool => $this->google->update(['custom_attributes' => ['domains' => ['google.test']]]));
    $this->task = Task::factory()->recycle([$this->user, $this->workspace])->create(['title' => 'Google renewal']);
});

it('picks a record for a new note with n and opens the form with it linked', function (): void {
    openCompaniesPage()
        ->keys('.fi-body', 'n')
        ->assertVisible(commandRow('without-record'))
        ->assertVisible(commandRow($this->google))
        ->fill(COMMAND_INPUT, 'google')
        ->assertVisible(commandRow($this->google).'[aria-selected="true"]')
        ->assertMissing("[data-command-row=\"task:{$this->task->getKey()}\"]")
        ->keys(COMMAND_INPUT, 'Enter')
        ->assertSeeIn(OPEN_FORM, 'Google')
        ->assertMissing(COMMAND_INPUT)
        ->assertNoJavaScriptErrors();
});

it('creates a note without a record', function (): void {
    openCompaniesPage()
        ->keys('.fi-body', 'Control+k')
        ->click(commandRow('create-note'))
        ->click(commandRow('without-record'))
        ->assertVisible(OPEN_FORM)
        ->assertDontSeeIn(OPEN_FORM, 'Google');
});

it('skips the picker on a record page', function (): void {
    visitAs($this->user, "/app/{$this->workspace->slug}/companies/{$this->google->getKey()}", 1440, 900)
        ->assertScript(asyncAlpineComponentsLoaded())
        ->keys('.fi-body', 'n')
        ->assertSeeIn(OPEN_FORM, 'Google')
        ->assertMissing(COMMAND_INPUT);
});

it('goes back to quick actions from the picker', function (): void {
    openCompaniesPage()
        ->keys('.fi-body', 'n')
        ->fill(COMMAND_INPUT, 'goo')
        ->click('[data-command-back]')
        ->assertVisible(commandRow('create-task'))
        ->assertMissing(commandRow('without-record'))
        ->assertValue(COMMAND_INPUT, '')
        ->assertScript('document.activeElement.getAttribute("role") === "combobox"');
});

it('asks for the type, then opens the form with the typed name', function (): void {
    $page = openCompaniesPage()
        ->keys('.fi-body', '/')
        ->fill(COMMAND_INPUT, 'Halden Works')
        ->assertVisible('[data-command-empty]')
        ->assertVisible('[data-command-empty-offer]')
        ->assertVisible(commandRow('create-new'))
        ->keys(COMMAND_INPUT, 'Enter')
        ->fill(COMMAND_INPUT, 'company')
        ->assertMissing(commandRow('create-task'))
        ->keys(COMMAND_INPUT, 'Enter')
        ->assertVisible(OPEN_FORM);

    expect($page->script('[...document.querySelectorAll(".fi-modal-open input")].map((input) => input.value)'))->toContain('Halden Works')
        ->and(Company::query()->withoutGlobalScopes()->where('name', 'Halden Works')->exists())->toBeFalse();
});

it('leaves the list for a new company without an error', function (): void {
    openCompaniesPage()
        ->keys('.fi-body', '/')
        ->fill(COMMAND_INPUT, 'Halden Works')
        ->click(commandRow('create-new'))
        ->click(commandRow('create-company'))
        ->assertVisible(OPEN_FORM)
        ->click(OPEN_FORM.' button[type="submit"]')
        ->assertPathContains('/companies/')
        ->assertSee('Halden Works')
        ->wait(1.5)
        ->assertNoJavaScriptErrors();
});

it('offers to create what quick actions cannot find, below any matching command', function (): void {
    $page = openCompaniesPage()
        ->keys('.fi-body', 'Control+k')
        ->fill(COMMAND_INPUT, 'google')
        ->assertVisible(commandRow($this->google))
        ->assertMissing(commandRow('create-new'))
        ->fill(COMMAND_INPUT, 'invite')
        ->assertVisible(commandRow('create-new'))
        ->assertVisible(commandRow('invite').'[aria-selected="true"]')
        ->fill(COMMAND_INPUT, 'Halden Works')
        ->assertVisible('[data-command-empty]')
        ->assertVisible(commandRow('create-new').'[aria-selected="true"]')
        ->keys(COMMAND_INPUT, 'Enter')
        ->click(commandRow('create-company'))
        ->assertVisible(OPEN_FORM);

    expect($page->script('[...document.querySelectorAll(".fi-modal-open input")].map((input) => input.value)'))->toContain('Halden Works');
});

it('finds a command only by the start of its words', function (): void {
    openCompaniesPage()
        ->keys('.fi-body', 'Control+k')
        ->fill(COMMAND_INPUT, 'vite')
        ->assertMissing(commandRow('invite'))
        ->fill(COMMAND_INPUT, 'team inv')
        ->assertVisible(commandRow('invite'))
        ->fill(COMMAND_INPUT, 'companies')
        ->assertVisible(commandRow('go-companies'))
        ->assertMissing(commandRow('add-column'));
});

it('finds a command by the second half of a hyphenated word', function (): void {
    $this->user->update(['locale' => 'de']);

    openCompaniesPage()
        ->keys('.fi-body', 'Control+k')
        ->fill(COMMAND_INPUT, 'mail')
        ->assertVisible(commandRow('compose'))
        ->fill(COMMAND_INPUT, 'e-mail')
        ->assertVisible(commandRow('compose'))
        ->fill(COMMAND_INPUT, 'ail')
        ->assertMissing(commandRow('compose'));
});

it('stays on the type step when tab is pressed', function (): void {
    openCompaniesPage()
        ->keys('.fi-body', '/')
        ->fill(COMMAND_INPUT, 'Halden Works')
        ->click(commandRow('create-new'))
        ->keys(COMMAND_INPUT, 'Tab')
        ->wait(0.5)
        ->assertPathEndsWith('/companies')
        ->assertVisible(commandRow('create-company'));
});

it('lists the actions of the highlighted record with the command key', function (): void {
    openCompaniesPage()
        ->keys('.fi-body', '/')
        ->fill(COMMAND_INPUT, 'google.test')
        ->assertVisible(commandRow($this->google).'[aria-selected="true"]')
        ->keys(COMMAND_INPUT, 'Control+k')
        ->assertVisible(commandAction('open').'[aria-selected="true"]')
        ->assertVisible(commandAction('new-tab'))
        ->assertVisible(commandAction('copy'))
        ->assertVisible(commandAction('create-task'))
        ->assertVisible(commandAction('create-note'))
        ->keys(COMMAND_INPUT, 'ArrowUp')
        ->assertVisible(commandAction('create-note').'[aria-selected="true"]')
        ->keys(COMMAND_INPUT, 'Enter')
        ->assertSeeIn(OPEN_FORM, 'Google')
        ->assertNoJavaScriptErrors();
});

it('offers only open and new tab for a task', function (): void {
    openCompaniesPage()
        ->keys('.fi-body', '/')
        ->fill(COMMAND_INPUT, 'Google renewal')
        ->assertVisible(commandRow("task:{$this->task->getKey()}").'[aria-selected="true"]')
        ->keys(COMMAND_INPUT, 'Control+k')
        ->assertVisible(commandAction('new-tab'))
        ->assertCount('[data-command-action]', 2);
});

it('copies the domain of the highlighted company', function (): void {
    $page = openCompaniesPage();
    $page->script('navigator.clipboard.writeText = async (text) => { window.copiedText = text }');

    $page->keys('.fi-body', '/')
        ->fill(COMMAND_INPUT, 'google.test')
        ->assertVisible(commandRow($this->google).'[aria-selected="true"]')
        ->keys(COMMAND_INPUT, 'Control+k')
        ->click(commandAction('copy'))
        ->assertSee('Copied google.test to clipboard')
        ->assertScript('window.copiedText === "google.test"');
});

it('closes the menu, then the step, then the window with escape', function (): void {
    openCompaniesPage()
        ->keys('.fi-body', '/')
        ->fill(COMMAND_INPUT, 'google.test')
        ->assertVisible(commandRow($this->google).'[aria-selected="true"]')
        ->keys(COMMAND_INPUT, 'Control+k')
        ->assertVisible(commandAction('open'))
        ->keys(COMMAND_INPUT, 'Escape')
        ->assertMissing(commandAction('open'))
        ->assertVisible(commandRow($this->google))
        ->click(commandRow('create-new'))
        ->assertVisible(commandRow('create-task'))
        ->keys(COMMAND_INPUT, 'Escape')
        ->assertMissing(commandRow('create-task'))
        ->assertValue(COMMAND_INPUT, 'google.test')
        ->assertVisible(commandRow($this->google))
        ->keys(COMMAND_INPUT, 'Escape')
        ->assertMissing(COMMAND_INPUT);
});

it('opens the task form with t', function (): void {
    openCompaniesPage()
        ->keys('.fi-body', 't')
        ->assertSeeIn(OPEN_FORM, 'Create task')
        ->assertMissing(COMMAND_INPUT);
});

it('updates the star on the record page when the window changes the favorite', function (): void {
    visitAs($this->user, "/app/{$this->workspace->slug}/companies/{$this->google->getKey()}", 1440, 900)
        ->assertScript(asyncAlpineComponentsLoaded())
        ->assertVisible(PAGE_STAR.'[aria-pressed="false"]')
        ->keys('.fi-body', 'Control+k')
        ->click(commandRow('favorite'))
        ->assertVisible(PAGE_STAR.'[aria-pressed="true"]')
        ->keys('.fi-body', 'Control+k')
        ->assertSeeIn(commandRow('favorite'), 'Remove from favorites')
        ->click(commandRow('favorite'))
        ->assertVisible(PAGE_STAR.'[aria-pressed="false"]')
        ->assertNoJavaScriptErrors();
});

it('offers to remove a favorite added with the star on the record page', function (): void {
    visitAs($this->user, "/app/{$this->workspace->slug}/companies/{$this->google->getKey()}", 1440, 900)
        ->assertScript(asyncAlpineComponentsLoaded())
        ->click(PAGE_STAR)
        ->assertVisible(PAGE_STAR.'[aria-pressed="true"]')
        ->keys('.fi-body', 'Control+k')
        ->assertSeeIn(commandRow('favorite'), 'Remove from favorites')
        ->click(commandRow('favorite'))
        ->assertVisible(PAGE_STAR.'[aria-pressed="false"]');
});

it('copies an address from the side panel', function (): void {
    $page = openCompaniesPage();
    $page->script('navigator.clipboard.writeText = async (text) => { window.copied = text }');

    $page->keys('.fi-body', '/')
        ->fill(COMMAND_INPUT, 'google.test')
        ->click('[data-command-preview] button[aria-label="Copy google.test to clipboard"]')
        ->assertScript('window.copied', 'https://google.test')
        ->assertVisible(COMMAND_INPUT)
        ->assertNoJavaScriptErrors();
});

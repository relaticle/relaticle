<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Features\EmailIntegration;
use App\Livewire\App\CommandMenu;
use App\Models\Company;
use App\Models\People;
use App\Models\SavedView;
use App\Models\User;
use App\Support\CurrentWorkspace;
use Laravel\Pennant\Feature;
use Relaticle\EmailIntegration\Models\ConnectedAccount;

mutates(CommandMenu::class);

beforeEach(function (): void {
    $this->withVite();

    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->ownedWorkspaces()->first();
    $this->company = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Google']);
    $this->view = SavedView::factory()->for($this->user)->for($this->workspace)->create(['name' => 'Key accounts']);
});

it('opens the create view form', function (): void {
    openCompaniesPage()
        ->keys('.fi-body', 'Control+k')
        ->assertSeeIn('[data-command-menu] [role="group"][aria-label="Companies"]', 'Create view')
        ->click(commandRow('create-view'))
        ->assertVisible('.fi-modal-open .fi-modal-window')
        ->assertNoJavaScriptErrors();
});

it('adds a hidden attribute as a column', function (): void {
    $page = openCompaniesPage();
    $column = $page->script('document.querySelector("[data-add-column-item]").dataset.attribute');
    $name = $page->script('document.querySelector("[data-add-column-item]").dataset.text');

    $page->keys('.fi-body', 'Control+k')
        ->click(commandRow('add-column'))
        ->fill(COMMAND_INPUT, $name)
        ->assertVisible(commandRow("column-{$column}").'[aria-selected="true"]')
        ->keys(COMMAND_INPUT, 'Enter')
        ->assertMissing(COMMAND_INPUT)
        ->assertNotPresent("[data-add-column-item][data-attribute=\"{$column}\"]")
        ->assertSeeIn('.fi-ta-table thead', $name)
        ->assertNoJavaScriptErrors();
});

it('creates an attribute from the add column step', function (): void {
    openCompaniesPage()
        ->keys('.fi-body', 'Control+k')
        ->click(commandRow('add-column'))
        ->fill(COMMAND_INPUT, 'zzz no such attribute')
        ->assertVisible(commandRow('create-attribute').'[aria-selected="true"]')
        ->keys(COMMAND_INPUT, 'Enter')
        ->assertSeeIn('.fi-modal-open .fi-modal-window', 'Create new attribute')
        ->assertNoJavaScriptErrors();
});

it('goes back from the add column step', function (): void {
    openCompaniesPage()
        ->keys('.fi-body', 'Control+k')
        ->click(commandRow('add-column'))
        ->assertMissing(commandRow('create-view'))
        ->keys(COMMAND_INPUT, 'Escape')
        ->assertVisible(commandRow('create-view'));
});

it('names the open view and keeps it as a favorite', function (): void {
    openCompaniesPage()
        ->click('.fi-view-switcher .fi-dropdown-trigger button')
        ->click('[data-view-name="key accounts"] .fi-dropdown-list-item')
        ->assertSeeIn('.fi-view-switcher .fi-dropdown-trigger button', 'Key accounts')
        ->keys('.fi-body', 'Control+k')
        ->assertSeeIn('[data-command-menu] [role="group"][aria-label="Key accounts"]', 'Add to favorites')
        ->assertSeeIn('[data-command-menu] [role="group"][aria-label="Key accounts"]', 'Ask Rela')
        ->assertCount('[data-command-row^="ask"]', 1)
        ->click(commandRow('favorite-view'))
        ->assertSeeIn('.fi-sidebar-favorites', 'Key accounts')
        ->keys('.fi-body', 'Control+k')
        ->assertSeeIn(commandRow('favorite-view'), 'Remove from favorites')
        ->click(commandRow('favorite-view'))
        ->assertMissing('.fi-sidebar-favorites')
        ->assertNoJavaScriptErrors();
});

it('offers no favorite on a built-in view', function (): void {
    openCompaniesPage()
        ->keys('.fi-body', 'Control+k')
        ->assertVisible(commandRow('create-view'))
        ->assertMissing(commandRow('favorite-view'))
        ->assertMissing(commandRow('send-email'));
});

it('emails the selected rows', function (): void {
    Feature::define(EmailIntegration::class, true);
    ConnectedAccount::factory()->for($this->user)->for($this->workspace)->create();
    People::factory()->recycle([$this->user, $this->workspace])->count(2)->create()
        ->each(fn (People $person, int $index): mixed => resolve(CurrentWorkspace::class)->within($this->workspace, fn (): bool => $person->update(['custom_attributes' => ['emails' => ["buyer{$index}@halden.test"]]])));

    visitAs($this->user, "/app/{$this->workspace->slug}/people", 1440, 900)
        ->assertScript(asyncAlpineComponentsLoaded())
        ->keys('.fi-body', 'Control+k')
        ->assertVisible(commandRow('create-view'))
        ->assertMissing(commandRow('send-email'))
        ->keys(COMMAND_INPUT, 'Escape')
        ->click('.fi-ta-record-checkbox >> nth=0')
        ->click('.fi-ta-record-checkbox >> nth=1')
        ->keys('.fi-body', 'Control+k')
        ->assertSeeIn(commandRow('send-email'), '2 selected')
        ->click(commandRow('send-email'))
        ->assertVisible('#email-composer-subject')
        ->assertNoJavaScriptErrors();
});

it('keeps the list actions off a record page', function (): void {
    visitAs($this->user, "/app/{$this->workspace->slug}/companies/{$this->company->getKey()}", 1440, 900)
        ->assertScript(asyncAlpineComponentsLoaded())
        ->keys('.fi-body', 'Control+k')
        ->assertVisible(commandRow('favorite'))
        ->assertVisible(commandRow('ask'))
        ->assertMissing(commandRow('create-view'))
        ->assertMissing(commandRow('add-column'));
});

it('does not let a viewer create an attribute', function (): void {
    $viewer = User::factory()->create(['current_workspace_id' => $this->workspace->getKey()]);
    $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);
    $this->user = $viewer;

    openCompaniesPage()
        ->keys('.fi-body', 'Control+k')
        ->click(commandRow('add-column'))
        ->fill(COMMAND_INPUT, 'zzz no such attribute')
        ->assertVisible('[data-command-empty]')
        ->assertMissing('[data-command-empty-offer]')
        ->assertMissing(commandRow('create-attribute'));
});

it('offers a board its view but no column', function (): void {
    visitAs($this->user, "/app/{$this->workspace->slug}/opportunities/board", 1440, 900)
        ->assertScript(asyncAlpineComponentsLoaded())
        ->keys('.fi-body', 'Control+k')
        ->assertVisible(commandRow('create-view'))
        ->assertMissing(commandRow('add-column'));
});

it('marks the open favorite view in the sidebar as views switch', function (): void {
    favoriteFor($this->user, $this->workspace, $this->view, 1);
    $row = '.fi-sidebar-favorites a[aria-label^="Key accounts"]';

    visitAs($this->user, "/app/{$this->workspace->slug}/companies?view={$this->view->getKey()}", 1440, 900)
        ->assertScript(asyncAlpineComponentsLoaded())
        ->assertVisible("{$row}[aria-current=\"page\"]")
        ->click('.fi-view-switcher .fi-dropdown-trigger button')
        ->click('[data-view-kind="list"] .fi-dropdown-list-item')
        ->assertVisible("{$row}:not([aria-current])")
        ->click('.fi-view-switcher .fi-dropdown-trigger button')
        ->click('[data-view-name="key accounts"] .fi-dropdown-list-item')
        ->assertVisible("{$row}[aria-current=\"page\"]")
        ->assertNoJavaScriptErrors();
});

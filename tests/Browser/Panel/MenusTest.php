<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\People;
use App\Models\User;
use App\Support\CurrentWorkspace;
use Pest\Browser\Api\AwaitableWebpage;
use Relaticle\CustomAttributes\Enums\RelationshipCardinality;
use Tests\Helpers\RecordFieldFixture;

beforeEach(function (): void {
    $this->withVite();
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = menusWorkspace($this->user);
});

it('draws every menu with the shared row, icon and corner spec', function (string $path, array $steps, string $holds, array $differs = [], string $icons = 'svg'): void {
    if ($path === 'opportunities/board') {
        addBoardChoiceField($this->user);
    }

    $page = visitAs($this->user, rtrim("/app/{$this->workspace->slug}/{$path}", '/'), 1440, 900);

    expect(openMenuBy($page, $steps, $holds)->script(menuMetrics($icons)))->toBe([
        'rows' => [32],
        'pitch' => [32],
        'icons' => [16],
        'panelRadius' => '10px',
        'rowRadius' => ['6px'],
        ...$differs,
    ]);
    $page->assertNoJavaScriptErrors();
})->with([
    'views' => ['companies', [SWITCH_VIEW], 'Create new view', ['icons' => [14, 16]]],
    'view settings' => ['companies', [VIEW_SETTINGS], 'Add attribute to view'],
    'filter field picker' => ['companies', ['[data-filter-add]'], 'Deleted records'],
    'import and export' => ['companies', [IMPORT_AND_EXPORT], 'Export'],
    'column header' => ['companies', [CREATED_AT_MENU], 'Sort ascending'],
    'add column' => ['companies', [byRole('button', 'Add column')], 'LinkedIn'],
    'board filter field picker' => ['opportunities/board', ['[data-filter-add]'], 'Region'],
    'board sort menu' => ['opportunities/board', [byRole('button', 'Sort')], 'Region'],
    'board view settings' => ['opportunities/board', [VIEW_SETTINGS], 'Grouped by'],
    'task board view settings' => ['tasks/board', [VIEW_SETTINGS], 'Grouped by'],
    'board grouped by' => ['opportunities/board', [VIEW_SETTINGS, '[data-board-setting="field"]'], 'Region'],
    'board visible columns' => ['opportunities/board', [VIEW_SETTINGS, '[data-board-setting="columns"]'], 'Qualification'],
    'board lanes' => ['opportunities/board', [VIEW_SETTINGS, '[data-board-setting="lanes"]'], 'Company'],
    'board add attribute' => ['opportunities/board', [VIEW_SETTINGS, '[data-board-setting="add"]'], 'Created By'],
    'board attribute row menu' => ['opportunities/board', [VIEW_SETTINGS, '[role=group] [data-drag-key] [data-row-menu] >> nth=0'], 'Remove from card'],
    'board import and export' => ['opportunities/board', [IMPORT_AND_EXPORT], 'Export'],
    'filter chip condition menu' => ['companies'.nameFilter(), ['[data-filter-segment="condition"]'], 'contains'],
    'filter chip value checklist' => [fn (): string => 'companies'.regionFilter($this->user), ['[data-filter-segment="value"]'], 'Region 14', ['icons' => [14]], '[role=option] > span:first-child'],
    'filter group menu' => ['tasks', ['[data-filter-group]'], 'Priority'],
    'filter chip kebab' => ['companies'.nameFilter(), ['[data-filter-chip] >> internal:role=button[name=/^More options/]'], 'Remove filter', ['pitch' => []]],
    'filter deleted mode' => ['companies', ['[data-filter-add]', byRole('option', 'Deleted records')], 'only'],
    'views row menu' => ['companies', [SWITCH_VIEW, '[data-view-actions] >> nth=0'], 'Move down'],
    'view settings row menu' => ['companies', [VIEW_SETTINGS, '[role=group] [data-row-menu] >> nth=1'], 'Hide', ['pitch' => []]],
    'board stage menu' => ['opportunities/board', ['[data-board] [data-column-handle] >> nth=1'], 'Collapse'],
    'board stage row menu' => ['opportunities/board', [VIEW_SETTINGS, '[data-board-setting="columns"]', boardSettings('internal:role=button[name=/^Actions for/] >> nth=0')], 'Move up'],
    'chat model picker' => ['', ['[data-model-picker]'], 'Auto', [], '[data-model-option-icon]'],
    'chat side panel history' => ['companies', [byRole('button', 'Ask Rela'), SIDE_PANEL_HISTORY], 'Birch renewal'],
    'chat side panel actions' => ['companies', [byRole('button', 'Ask Rela'), SIDE_PANEL_HISTORY, PICK_SIDE_PANEL_CHAT, SIDE_PANEL_ACTIONS], 'Copy'],
    'favorites folder menu' => ['companies', [byRole('button', 'Folder options')], 'Delete folder'],
    'favorite row menu' => ['companies', ['[data-favorite-kind="record"] button[aria-haspopup=menu]'], 'Move up'],
    'favorite row folder picker' => ['companies', ['[data-favorite-kind="record"] button[aria-haspopup=menu]', byRole('menuitem', 'Move favorite to')], 'No folder', ['pitch' => []]],
    'relationship cell records' => [function (): string {
        RecordFieldFixture::paired($this->workspace, 'company', 'people', 'contacts', 'employer', RelationshipCardinality::OneToMany);
        resolve(CurrentWorkspace::class)->within($this->workspace, fn (): mixed => Company::factory()->recycle([$this->user, $this->workspace])->create()->saveCustomAttributes([
            'contacts' => People::factory()->count(3)->recycle([$this->user, $this->workspace])->create(['name' => 'Ana Costa'])->modelKeys(),
        ]));

        return 'companies';
    }, ['td[data-column="custom_attributes.contacts"] [aria-haspopup=menu] span[aria-hidden=true]'], 'Ana Costa', ['icons' => [20]], ':is(img, [data-record-icon])'],
    'value menu' => ['companies', [fn (AwaitableWebpage $page) => $page->rightClick(FILLED_DOMAIN)], 'Copy'],
]);

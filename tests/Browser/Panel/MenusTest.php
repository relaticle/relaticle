<?php

declare(strict_types=1);

use App\Data\TableStateData;
use App\Enums\CrmEntity;
use App\Enums\WorkspaceRole;
use App\Models\Company;
use App\Models\People;
use App\Models\SavedView;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Pest\Browser\Api\AwaitableWebpage;
use Relaticle\CustomAttributes\Enums\RelationshipCardinality;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\Sequences\Actions\PublishSequence;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Actions\SetSequenceEnabled;
use Relaticle\Sequences\Livewire\EnrollRecords;
use Tests\Helpers\RecordFieldFixture;
use Tests\Helpers\WorkspaceCustomAttribute;

beforeEach(function (): void {
    $this->withVite();

    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->ownedWorkspaces()->first();
    $companies = Company::factory()->recycle([$this->user, $this->workspace])->count(3)->create();
    TenantContextService::setTenantId($this->workspace->getKey());
    $companies->first()->saveCustomAttributes(['domains' => ['birch.test']]);
    hideListColumns($this->user, $this->workspace, CrmEntity::Company, 'custom_attributes.linkedin');

    foreach (['Hot leads', 'Renewals'] as $name) {
        SavedView::factory()->for($this->user)->for($this->workspace)->create([
            'name' => $name,
            'state' => new TableStateData(sort: 'name:desc'),
        ]);
    }

    foreach (['menus-acme' => 'Acme onboarding', 'menus-birch' => 'Birch renewal'] as $id => $title) {
        DB::table('agent_conversations')->insert([
            'id' => $id,
            'participant_type' => 'user',
            'participant_id' => $this->user->getKey(),
            'workspace_id' => $this->workspace->getKey(),
            'title' => $title,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
});

const BOARD_MAIN_ROWS = '.fi-board-main-view .fi-dropdown-list-item, .fi-board-main-view .fi-board-switch-row, .fi-board-main-view .fi-ta-views-row';

const BOARD_MAIN_ICONS = '.fi-board-main-view .fi-dropdown-list-item > svg, .fi-board-main-view .fi-board-switch-row > svg, .fi-board-main-view .fi-board-stage-grip svg, .fi-board-main-view .fi-board-stage-mark svg, .fi-board-main-view .fi-ta-views-row-actions svg';

it('draws every menu with the shared row, icon and corner spec', function (mixed $open, string $panel, string $rows, string $icons, string $path = 'companies', array $steps = [], array $differs = [], bool $region = false, bool $favorites = false, bool $links = false): void {
    if ($path === 'opportunities/board') {
        addBoardChoiceField($this->user);
    }

    if ($path === 'sequences/library') {
        $this->workspace->users()->attach(User::factory()->create(['name' => 'Tom Teammate']), ['role' => WorkspaceRole::Member->value]);
        resolve(SaveSequence::class)->execute($this->user, null, ['name' => 'Annual renewal'], 0);
        $path = 'sequences';
    }

    if (in_array($path, ['sequences/editor', 'sequences/email', 'sequences/enrollment', 'sequences/mailbox', 'sequences/report'], true)) {
        $sequence = resolve(SaveSequence::class)->execute($this->user, null, [
            'name' => 'Annual renewal',
            'steps' => [['id' => (string) Str::ulid(), 'title' => 'Review terms', ...match ($path) {
                'sequences/email' => ['kind' => 'email'],
                'sequences/mailbox' => ['kind' => 'email', 'mode' => 'automatic', 'subject' => 'Your renewal', 'body' => '<p>Hello</p>'],
                default => ['kind' => 'task'],
            }]],
        ], 0);
        foreach ($path === 'sequences/mailbox' ? ['Mia Stone', 'Tom Baker'] : [] as $name) {
            $this->workspace->users()->attach($teammate = User::factory()->create(['name' => $name]), ['role' => WorkspaceRole::Member->value]);
            ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create(['workspace_id' => $this->workspace->id, 'user_id' => $teammate->id]));
        }
        if (in_array($path, ['sequences/enrollment', 'sequences/mailbox'], true)) {
            resolve(PublishSequence::class)->execute($this->user, $sequence, 1);
            $person = People::factory()->for($this->workspace)->create(['custom_attributes' => ['emails' => ['alex@northwind.test']]]);
            $path = 'people/'.$person->id;
        } elseif ($path === 'sequences/report') {
            $this->actingAs($this->user);
            Filament::setTenant($this->workspace);
            resolve(PublishSequence::class)->execute($this->user, $sequence, 1);
            resolve(SetSequenceEnabled::class)->execute($this->user, $sequence, 2, true);
            livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [Company::query()->value('id') => 'company'])->call('start')->assertHasNoErrors();
            $path = "sequences/{$sequence->id}?tab=recipients";
        } else {
            $path = 'sequences/'.$sequence->id;
        }
    }

    if ($links) {
        RecordFieldFixture::paired($this->workspace, 'company', 'people', 'contacts', 'employer', RelationshipCardinality::OneToMany);
        $this->actingAs($this->user);
        TenantContextService::setTenantId($this->workspace->getKey());
        Company::factory()->recycle([$this->user, $this->workspace])->create()->update(['custom_attributes' => [
            'contacts' => People::factory()->count(3)->recycle([$this->user, $this->workspace])->create()->modelKeys(),
        ]]);
    }

    if ($favorites) {
        $folder = favoriteFolderFor($this->user, $this->workspace, 'Q4 renewals', 1);
        favoriteFor($this->user, $this->workspace, Company::factory()->recycle([$this->user, $this->workspace])->create(), 1, $folder);
    }

    if ($region) {
        addCompanyRegionField($this->user);
        $option = (string) WorkspaceCustomAttribute::byCode($this->workspace->getKey(), 'company', 'region')->options->first()->getKey();
        $steps = str_replace('%option%', $option, $steps);
    }

    $page = visitAs($this->user, "/app/{$this->workspace->slug}/{$path}", 1440, 900);

    runMenuSteps($page, $steps);

    $open instanceof Closure ? $open($page) : $page->click($open);
    $page->assertVisible($panel);

    expect($page->script(menuMetrics($panel, $rows, $icons)))->toBe([
        'rows' => [32],
        'pitch' => [32],
        'icons' => [16],
        'panelRadius' => '10px',
        'rowRadius' => ['6px'],
        ...$differs,
    ]);
    $page->assertNoJavaScriptErrors();
})->with([
    'views' => ['.fi-view-switcher .fi-dropdown-trigger button', '.fi-ta-views-panel', '.fi-ta-views-row', '.fi-ta-views-save-current > svg'],
    'view settings' => ['.fi-view-settings-trigger', '.fi-view-settings-panel', '.fi-view-settings-row', '.fi-view-settings-handle > svg, [data-view-settings-add] > svg'],
    'filter field picker' => ['[data-filter-add]', '.fi-filter-pop-picker', '.fi-filter-item', '.fi-filter-item > svg'],
    'sequence sort' => ['[data-sequence-sort]', '[data-sequence-sort-panel]', '.fi-dropdown-list-item', '.fi-dropdown-list-item > svg', 'sequences'],
    'sequence author' => ['[data-sequence-filter]', '[data-sequence-author-panel]', '.fi-dropdown-list-item', '.fi-dropdown-list-item img', 'sequences', [], ['pitch' => []]],
    'sequence group' => ['[data-sequence-group]', '[data-sequence-group-panel]', '.fi-dropdown-list-item', '.fi-dropdown-list-item > svg', 'sequences'],
    'sequence status' => ['[data-state-filter]', '[data-state-panel]', '.fi-dropdown-list-item', '.fi-menu-check', 'sequences?state=draft'],
    'sequence row menu' => ['[data-sequence-menu]', '[data-sequence-menu-panel]', '.fi-dropdown-list-item', '.fi-dropdown-list-item > svg', 'sequences/library'],
    'sequence add person' => ['[data-add-person]', '[data-add-person-panel]', '.fi-dropdown-list-item', '.fi-dropdown-list-item img', 'sequences/library', ['[data-sequence-menu]', '[data-share-sequence]'], ['pitch' => []]],
    'sequence views' => ['[data-sequence-views]', '[data-sequence-views-panel]', '.fi-dropdown-list-item', '.fi-menu-check', 'sequences'],
    'sequence add step' => ['[data-add-step]', '[data-step-picker]', '.fi-dropdown-list-item', '.fi-dropdown-list-item > svg', 'sequences/editor'],
    'sequence step actions' => ['[data-step-actions]', '[data-step-menu]', '.fi-dropdown-list-item', '.fi-dropdown-list-item > svg', 'sequences/editor'],
    'sequence variable picker' => ['[data-sequence-field=subject] [data-insert-variable]', '[data-sequence-field=subject] [data-variable-picker]', '[data-variable-option]', '[data-variable-option] svg, .fi-filter-find > svg', 'sequences/email', ['[data-sequence-field=subject] .sequence-field']],
    'sequence owner' => ['[data-owner]', 'dialog .fi-ta-views-panel', '[data-owner-id]', '[data-owner-id] img', 'sequences/enrollment', ['[data-enroll-record]'], ['pitch' => []]],
    'sequence start date' => ['[data-range-filter]', '.fi-dropdown-panel:has(> [data-range-panel])', '.fi-dropdown-list-item', '.fi-menu-check', 'sequences/report', ['[data-insights-toggle]']],
    'sequence address' => ['[data-address]', 'dialog aside .fi-dropdown-panel', '[data-option]', '.fi-menu-check', 'sequences/enrollment', ['[data-enroll-record]']],
    'sequence mailbox' => ['[data-choose-mailbox]', '.fi-dropdown-panel:has([data-ask-mailbox])', '[data-ask-mailbox]', '[data-ask-mailbox] > svg', 'sequences/mailbox', ['[data-enroll-record]']],
    'import and export' => ['.fi-header button.fi-ac-btn-group:visible', '.fi-header .fi-dropdown-panel:not([style*="display: none"])', '.fi-dropdown-list-item', '.fi-dropdown-list-item > svg'],
    'column header' => ["th[x-data^=\"resizableColumn('created_at'\"] [data-column-menu-trigger]", '.fi-ta-column-menu', '.fi-dropdown-list-item', '.fi-dropdown-list-item > svg'],
    'add column' => ['[data-add-column-trigger]', '.fi-ta-add-column-menu', '.fi-ta-add-column-menu .fi-dropdown-list-item', '.fi-ta-add-column-menu .fi-dropdown-list-item > svg', 'companies', [ADD_COLUMN_IN_VIEW]],
    'board filter field picker' => ['[data-filter-add]', '.fi-filter-pop-picker', '.fi-filter-item', '.fi-filter-item > svg', 'opportunities/board'],
    'board sort menu' => ['[data-filter-sort]', '[data-sort-pop]', '.fi-filter-item', '.fi-filter-item > svg', 'opportunities/board'],
    'board view settings' => ['.fi-view-settings-trigger', '[data-board-view-settings]', BOARD_MAIN_ROWS, BOARD_MAIN_ICONS, 'opportunities/board'],
    'board grouped by' => ['[data-board-column-field-trigger]', '[data-board-view-settings]', '[data-board-panel="grouping"] .fi-dropdown-list-item', '[data-board-panel="grouping"] .fi-dropdown-list-item > svg', 'opportunities/board', ['.fi-view-settings-trigger']],
    'board visible columns' => ['[data-board-columns-trigger]', '[data-board-view-settings]', '[data-board-panel="columns"] .fi-ta-views-row', '[data-board-panel="columns"] .fi-board-stage-row svg', 'opportunities/board', ['.fi-view-settings-trigger']],
    'board lanes' => ['[data-board-lanes-trigger]', '[data-board-view-settings]', '[data-board-panel="lanes"] .fi-dropdown-list-item', '[data-board-panel="lanes"] .fi-dropdown-list-item > svg', 'opportunities/board', ['.fi-view-settings-trigger']],
    'board add attribute' => ['[data-board-add-attribute]', '[data-board-view-settings]', '[data-board-panel="add"] .fi-dropdown-list-item', '[data-board-panel="add"] .fi-dropdown-list-item > svg', 'opportunities/board', ['.fi-view-settings-trigger']],
    'board attribute row menu' => ['[data-board-view-settings] [data-attribute-actions] >> nth=0', '.fi-board-stages-row-menu', '.fi-dropdown-list-item', '.fi-dropdown-list-item > svg', 'opportunities/board', ['.fi-view-settings-trigger']],
    'board import and export' => ['.fi-board-header-actions button.fi-ac-btn-group:visible', '.fi-board-header-actions .fi-dropdown-panel:not([style*="display: none"])', '.fi-dropdown-list-item', '.fi-dropdown-list-item > svg', 'opportunities/board'],
    'filter chip condition menu' => ['[data-filter-chip] [data-filter-segment="condition"]', '[data-filter-chip] .fi-filter-pop', '.fi-filter-item', '.fi-filter-item > svg', 'companies', [CHIP_RULES]],
    'filter chip value checklist' => ['[data-filter-chip] [data-filter-segment="value"]', '[data-filter-chip] .fi-filter-pop', '.fi-filter-item', '.fi-filter-box', 'companies', [REGION_CHIP_RULES], ['icons' => [14]], true],
    'filter group menu' => ['[data-filter-group]', '.fi-filter-pop', '.fi-filter-item', '.fi-filter-item > svg', 'tasks'],
    'filter chip kebab' => ['[data-filter-chip] [data-filter-more]', '[data-filter-chip] .fi-filter-pop', '.fi-filter-item', '.fi-filter-item > svg', 'companies', [CHIP_RULES], ['pitch' => []]],
    'filter deleted mode' => ['[data-deleted-mode-trigger]', '[data-filter-deleted] .fi-filter-pop', '.fi-filter-item', '.fi-filter-item > svg', 'companies', [DELETED_CHIP]],
    'views row menu' => ['.fi-ta-views-row[data-view-kind=list] [data-view-actions]', '.fi-ta-views-row-menu', '.fi-dropdown-list-item', '.fi-dropdown-list-item > svg', 'companies', ['.fi-view-switcher .fi-dropdown-trigger button']],
    'view settings row menu' => ['[data-view-settings-menu] >> nth=0', '.fi-view-settings-row-menu', '.fi-dropdown-list-item', '.fi-dropdown-list-item > svg', 'companies', ['.fi-view-settings-trigger'], ['pitch' => []]],
    'board stage menu' => ['[data-column-root] .ff-column-heading >> nth=1', '.ff-column-menu > .fi-dropdown-panel:not([style*="display: none"])', '.fi-dropdown-list-item', '.fi-dropdown-list-item > svg', 'opportunities/board'],
    'board stage row menu' => ['[data-stage-actions] >> nth=0', '.fi-board-stages-row-menu', '.fi-dropdown-list-item', '.fi-dropdown-list-item > svg', 'opportunities/board', ['.fi-view-settings-trigger', '[data-board-columns-trigger]']],
    'chat model picker' => ['[data-chat-context="dashboard"] [data-model-picker] > button', '[data-chat-context="dashboard"] [data-model-menu]', '[data-model-option]', '[data-model-option-icon]', ''],
    'chat side panel history' => [SIDE_PANEL_HISTORY, '[data-history-menu]', '[data-history-row]', '[data-history-row] > svg', 'companies', [OPEN_SIDE_PANEL]],
    'chat side panel actions' => ['[data-chat-side-panel] button[aria-label="Chat actions"]', '[data-chat-actions-menu]', '.chat-menu-row', '.chat-menu-row > svg', 'companies', [OPEN_SIDE_PANEL, SIDE_PANEL_HISTORY, PICK_SIDE_PANEL_CHAT], ['pitch' => [32, 41]]],
    'favorites folder menu' => ['.fi-sidebar-favorites-folder [aria-label="Folder options"]', '.fi-sidebar-favorites-folder-menu', '.fi-dropdown-list-item', '.fi-dropdown-list-item > svg', 'companies', [], [], false, true],
    'favorite row menu' => ['[data-favorite-kind="record"] button[aria-label$=" options"]', '.fi-sidebar-favorite-menu', '.fi-dropdown-list-item', '.fi-dropdown-list-item > svg', 'companies', [], [], false, true],
    'relationship cell records' => ['[class~="fi-ta-cell-custom-attributes.contacts"] [aria-haspopup=menu] span[aria-hidden=true]', '[data-menu-panel][role=menu]:not([data-chat-actions-menu])', '[role=menuitem]', '[role=menuitem] :is(img, [data-record-icon])', 'companies', [], ['icons' => [20]], false, false, true],
    'value menu' => [function (AwaitableWebpage $page): void {
        $page->script(VALUE_MENU_IN_VIEW);
        $page->wait(0.5)->rightClick(FILLED_DOMAIN);
    }, '.fi-value-menu', '.fi-dropdown-list-item', '.fi-dropdown-list-item > svg'],
    'favorite row folder picker' => ['.fi-sidebar-favorite-menu button[aria-haspopup=menu]', '.fi-sidebar-favorite-folder-picker', '.fi-dropdown-list-item', '.fi-dropdown-list-item > svg', 'companies', ['[data-favorite-kind="record"] button[aria-label$=" options"]'], ['pitch' => []], false, true],
]);

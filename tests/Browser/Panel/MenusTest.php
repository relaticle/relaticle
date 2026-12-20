<?php

declare(strict_types=1);

use App\Actions\CustomAttributes\CreateCustomAttribute;
use App\Data\TableStateData;
use App\Enums\CrmEntity;
use App\Models\Company;
use App\Models\People;
use App\Models\SavedView;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Pest\Browser\Api\AwaitableWebpage;
use Relaticle\CustomAttributes\Enums\RelationshipCardinality;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Relaticle\Sequences\Actions\PublishSequence;
use Relaticle\Sequences\Actions\SaveSequence;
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

function addBoardChoiceField(User $user): void
{
    resolve(CreateCustomAttribute::class)->execute($user, [
        'entity_type' => 'opportunity',
        'name' => 'Region',
        'code' => 'region',
        'type' => 'select',
        'options' => [['name' => 'Americas'], ['name' => 'Europe']],
    ]);
}

const CHIP_RULES = "js:Livewire.all().find((component) => component.name.includes('ListCompanies')).\$wire.\$call('setFilterRules', [{ field: 'name', condition: 'contains', value: 'chip' }])";

const REGION_CHIP_RULES = "js:Livewire.all().find((component) => component.name.includes('ListCompanies')).\$wire.\$call('setFilterRules', [{ field: 'custom_attributes.region', condition: 'is_any_of', value: ['%option%'] }])";

const ADD_COLUMN_IN_VIEW = 'js:document.querySelector("[data-add-column-trigger]").scrollIntoView({ inline: "end" })';

const FILLED_DOMAIN = '[class~="fi-ta-cell-custom-attributes.domains"] [data-value-menu-copy]';

const VALUE_MENU_IN_VIEW = "(() => { document.querySelector('[class~=\"fi-ta-cell-custom-attributes.domains\"] [data-value-menu-copy]').scrollIntoView({ inline: 'center' }); return true; })()";

const OPEN_SIDE_PANEL = '.fi-topbar-ask-btn';

const SIDE_PANEL_HISTORY = '[data-chat-side-panel] button[aria-label="View history"]';

const PICK_SIDE_PANEL_CHAT = '[data-chat-side-panel] [data-history-row] span[title="Acme onboarding"]';

const DELETED_CHIP = "js:Livewire.all().find((component) => component.name.includes('ListCompanies')).\$wire.\$call('setDeletedRecordsFilter', 'included')";

function addCompanyRegionField(User $user): void
{
    resolve(CreateCustomAttribute::class)->execute($user, [
        'entity_type' => 'company',
        'name' => 'Region',
        'code' => 'region',
        'type' => 'select',
        'options' => array_map(static fn (int $number): array => ['name' => "Region {$number}"], range(1, 14)),
    ]);
}

function runMenuSteps(AwaitableWebpage $page, array $steps): void
{
    foreach ($steps as $step) {
        if (str_starts_with($step, 'js:')) {
            $page->script(substr($step, 3));
            $page->wait(0.5);

            continue;
        }

        $page->click($step);
    }
}

it('draws every menu with the shared row, icon and corner spec', function (mixed $open, string $panel, string $rows, string $icons, string $path = 'companies', array $steps = [], array $differs = [], bool $region = false, bool $favorites = false, bool $links = false): void {
    if ($path === 'opportunities/board') {
        addBoardChoiceField($this->user);
    }

    if (in_array($path, ['sequences/editor', 'sequences/enrollment'], true)) {
        $sequence = resolve(SaveSequence::class)->execute($this->user, null, [
            'name' => 'Annual renewal',
            'steps' => [['id' => (string) Str::ulid(), 'kind' => 'call', 'title' => 'Review terms']],
        ], 0);
        if ($path === 'sequences/enrollment') {
            resolve(PublishSequence::class)->execute($this->user, $sequence, 1);
            $person = People::factory()->for($this->workspace)->create(['custom_attributes' => ['emails' => ['alex@northwind.test']]]);
            $path = 'people/'.$person->id;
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
    'sequence view settings' => ['[data-sequence-settings]', '[data-sequence-settings-panel]', '.fi-dropdown-list-item', '.fi-dropdown-list-item > svg', 'sequences'],
    'sequence add step' => ['[data-add-step]', '[data-step-picker]', '.fi-dropdown-list-item', '.fi-dropdown-list-item > svg', 'sequences/editor'],
    'sequence step actions' => ['[data-step-actions]', '[data-step-menu]', '.fi-dropdown-list-item', '.fi-dropdown-list-item > svg', 'sequences/editor'],
    'sequence owner' => ['[data-owner]', 'dialog .fi-ta-views-panel', '[data-owner-id]', '[data-owner-id] img', 'sequences/enrollment', ['[data-enroll-record]'], ['pitch' => []]],
    'sequence address' => ['[data-address]', 'dialog aside .fi-dropdown-panel', '[data-option]', '.fi-menu-check', 'sequences/enrollment', ['[data-enroll-record]']],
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

it('draws one keyboard focus ring on a header trigger, the filter button, a chip part and a column header', function (): void {
    $chip = "Livewire.all().find((component) => component.name.includes('ListCompanies')).\$wire.\$call('setFilterRules', [{ field: 'name', condition: 'contains', value: 'chip' }])";

    $page = visitAs($this->user, "/app/{$this->workspace->slug}/companies", 1440, 900);

    $page->script($chip);
    $page->assertPresent('[data-filter-chip] [data-filter-segment="field"]')
        ->keys('.fi-view-settings-trigger', 'Tab');

    $rings = $page->script(<<<'JS'
        (() => {
            const controls = [
                '.fi-view-switcher .fi-dropdown-trigger > button',
                '.fi-view-settings-trigger',
                '[data-filter-add]',
                '[data-filter-sort]',
                '[data-filter-chip] [data-filter-segment="field"]',
                'th[x-data^="resizableColumn(\'created_at\'"] [data-column-menu-trigger]',
            ];

            return controls.map((selector) => {
                const element = document.querySelector(selector);
                element.focus();
                const style = getComputedStyle(element);

                return [element.matches(':focus-visible'), style.outlineStyle, style.outlineWidth, style.outlineColor].join(' | ');
            });
        })()
        JS);

    expect(array_unique($rings))->toHaveCount(1);
    expect($rings[0])->toStartWith('true | solid | 2px | ');
    $page->assertNoJavaScriptErrors();
});

it('keeps a 4px gap on each side of a rule between menu groups', function (string $open): void {
    $page = visitAs($this->user, "/app/{$this->workspace->slug}/companies", 1440, 900);

    expect($page->click($open)->wait(0.4)->script(<<<'JS'
        (() => {
            const panel = [...document.querySelectorAll('.fi-dropdown-panel')].find((candidate) => getComputedStyle(candidate).display !== 'none');
            const shown = (element) => [...element.children].filter((child) => child.getClientRects().length > 0);
            const groups = shown(panel);

            return [...new Set(groups.slice(1).flatMap((group, index) => {
                const previous = groups[index];
                const ruleUnderPrevious = parseFloat(getComputedStyle(previous).borderBottomWidth);
                const ruleTop = ruleUnderPrevious > 0 ? previous.getBoundingClientRect().bottom - ruleUnderPrevious : group.getBoundingClientRect().top;
                const ruleBottom = ruleUnderPrevious > 0 ? previous.getBoundingClientRect().bottom : ruleTop + parseFloat(getComputedStyle(group).borderTopWidth);

                return [
                    ...(previous.matches('.fi-dropdown-list') ? [Math.round(ruleTop - shown(previous).at(-1).getBoundingClientRect().bottom)] : []),
                    ...(group.matches('.fi-dropdown-list') ? [Math.round(shown(group)[0].getBoundingClientRect().top - ruleBottom)] : []),
                ];
            }))];
        })()
        JS))->toBe([4]);
    $page->assertNoJavaScriptErrors();
})->with([
    'user menu' => ['button[aria-label="User menu"]'],
    'column header' => ["th[x-data^=\"resizableColumn('created_at'\"] [data-column-menu-trigger]"],
]);

it('draws a rule only between the groups a menu shows', function (array $steps, string $panel): void {
    $page = visitAs($this->user, "/app/{$this->workspace->slug}/companies", 1440, 900);

    foreach ($steps as [$action, $selector]) {
        $page->{$action}($selector);
    }

    $page->assertVisible($panel);

    expect($page->script(<<<JS
        (() => {
            const groups = [...document.querySelector('{$panel}').children].filter((group) => group.getClientRects().length > 0);
            const first = getComputedStyle(groups[0]);
            const last = getComputedStyle(groups.at(-1));

            return { top: first.paddingTop, bottom: last.paddingBottom, rule: last.borderBottomWidth };
        })()
        JS))->toBe(['top' => '0px', 'bottom' => '0px', 'rule' => '0px']);
    $page->assertNoJavaScriptErrors();
})->with([
    'view settings on a column that cannot hide' => [[['click', '.fi-view-settings-trigger'], ['click', '[data-column-locked] [data-view-settings-menu]']], '.fi-view-settings-row-menu'],
    'views on the default list' => [[['click', '.fi-view-switcher .fi-dropdown-trigger button'], ['hover', '.fi-ta-views-row[data-view-kind=list]'], ['click', '.fi-ta-views-row[data-view-kind=list] [data-view-actions]']], '.fi-ta-views-row-menu'],
    'column header that cannot sort' => [[
        ['assertPresent', "th[x-data^=\"resizableColumn('custom_attributes.domains'\"] [data-column-menu-trigger]"],
        ['script', "document.querySelector(`th[x-data^=\"resizableColumn('custom_attributes.domains'\"] [data-column-menu-trigger]`).click()"],
    ], '.fi-ta-column-menu'],
]);

it('keeps a long menu above the window edge and scrolls only its list', function (string $open, string $panel, string $list, array $steps = [], bool $region = false): void {
    foreach (range(1, 8) as $index) {
        SavedView::factory()->for($this->user)->for($this->workspace)->create(['name' => "Pipeline {$index}"]);
    }

    if ($region) {
        addCompanyRegionField($this->user);
        $option = (string) WorkspaceCustomAttribute::byCode($this->workspace->getKey(), 'company', 'region')->options->first()->getKey();
        $steps = str_replace('%option%', $option, $steps);
    }

    $page = visitAs($this->user, "/app/{$this->workspace->slug}/companies", 1440, 320);

    runMenuSteps($page, $steps);

    $page->click($open)->assertVisible($panel);

    expect($page->script(menuRoom($panel, $list)))->toBe([
        'height' => true,
        'bottom' => true,
        'listScrolls' => true,
        'panelScrolls' => false,
    ]);
    $page->assertNoJavaScriptErrors();
})->with([
    'views' => ['.fi-view-switcher .fi-dropdown-trigger button', '.fi-ta-views-panel', '.fi-ta-views-scroll'],
    'view settings' => ['.fi-view-settings-trigger', '.fi-view-settings-panel', '.fi-view-settings-scroll'],
    'add column' => ['[data-add-column-trigger]', '.fi-ta-add-column-menu', '.fi-ta-add-column-menu .fi-view-settings-scroll', [ADD_COLUMN_IN_VIEW]],
    'filter field picker' => ['[data-filter-add]', '.fi-filter-pop-picker', '[role=listbox]'],
    'filter chip value checklist' => ['[data-filter-chip] [data-filter-segment="value"]', '[data-filter-chip] .fi-filter-pop', '.fi-filter-options', [REGION_CHIP_RULES], true],
]);

function currentItem(string $current, string $other): string
{
    return <<<JS
        (async () => {
            await new Promise((resolve) => setTimeout(resolve, 300));

            const visible = (element) => element.getClientRects().length > 0;
            const current = [...document.querySelectorAll('{$current}')].find(visible);
            const other = [...document.querySelectorAll('{$other}')].find(visible);
            const label = (row) => row.querySelector('.fi-dropdown-list-item-label, .fi-filter-label') ?? row;
            const check = [...current.querySelectorAll('.fi-menu-check')].find(visible);

            return {
                check: check ? Math.round(check.getBoundingClientRect().width) : 0,
                trailing: check ? check.getBoundingClientRect().right > current.getBoundingClientRect().right - 48 : false,
                fill: getComputedStyle(current).backgroundColor,
                sameText: getComputedStyle(label(current)).color === getComputedStyle(label(other)).color,
                otherCheck: [...other.querySelectorAll('.fi-menu-check')].some(visible),
            };
        })()
        JS;
}

it('marks the current item with a trailing check and no fill', function (string $surface): void {
    $column = "th[x-data^=\"resizableColumn('created_at'\"] [data-column-menu-trigger]";
    $onBoard = str_starts_with($surface, 'board ');

    if ($onBoard) {
        addBoardChoiceField($this->user);
    }

    $favorited = Company::factory()->recycle([$this->user, $this->workspace])->create();

    if (str_starts_with($surface, 'favorite ')) {
        favoriteFolderFor($this->user, $this->workspace, 'Q4 renewals', 1);
        favoriteFor($this->user, $this->workspace, $favorited, 2);
    }

    $path = match (true) {
        $surface === 'favorite folder picker' => 'companies/'.$favorited->getKey(),
        $onBoard => 'opportunities/board',
        $surface === 'filter group' => 'tasks',
        $surface === 'chat model picker' => '',
        default => 'companies',
    };

    $page = visitAs($this->user, "/app/{$this->workspace->slug}/{$path}", 1440, 900);

    if (! in_array($surface, ['views', 'filter group', 'chat model picker', 'chat history', 'favorite folder picker'], true) && ! $onBoard) {
        $page->click($column)->click('[data-column-menu-item="sortAscending"]')->assertPresent('[data-filter-sort-label]');
    }

    [$current, $other] = match ($surface) {
        'views' => ['.fi-ta-views-row:has([aria-current])', '.fi-ta-views-row:not(:has([aria-current]))'],
        'sort chooser' => ['[data-sort-pop] .fi-filter-item[aria-selected="true"]', '[data-sort-pop] .fi-filter-item[aria-selected="false"]'],
        'column header' => ['.fi-ta-column-menu [aria-checked="true"]', '.fi-ta-column-menu [aria-checked="false"]'],
        'board grouped by' => ['[data-board-column-field][aria-checked="true"]', '[data-board-column-field][aria-checked="false"]'],
        'board lanes' => ['[data-board-grouping][aria-checked="true"]', '[data-board-grouping][aria-checked="false"]'],
        'filter group' => ['[data-group-option][aria-checked="true"]', '[data-group-option][aria-checked="false"]'],
        'chat model picker' => ['[data-chat-context="dashboard"] [data-model-option][aria-selected="true"]', '[data-chat-context="dashboard"] [data-model-option][aria-selected="false"]:not([aria-disabled="true"])'],
        'chat history' => ['[data-history-row][aria-current]', '[data-history-row]:not([aria-current])'],
        'favorite folder picker', 'favorite row folder picker' => ['.fi-dropdown-list-item:has(.fi-menu-check)', '.fi-dropdown-panel:has(.fi-menu-check) .fi-dropdown-list-item:not(:has(.fi-menu-check))'],
    };

    match ($surface) {
        'views' => $page->click('.fi-view-switcher .fi-dropdown-trigger button'),
        'sort chooser' => $page->click('[data-filter-sort]')->click('[data-sort-field]'),
        'column header' => $page->click($column),
        'board grouped by' => $page->click('.fi-view-settings-trigger')->click('[data-board-column-field-trigger]'),
        'board lanes' => $page->click('.fi-view-settings-trigger')->click('[data-board-lanes-trigger]'),
        'filter group' => $page->click('[data-filter-group]')->click('[data-group="priority_group"]'),
        'chat model picker' => $page->click('[data-chat-context="dashboard"] [data-model-picker] > button'),
        'chat history' => $page->click(OPEN_SIDE_PANEL)->click(SIDE_PANEL_HISTORY)->click(PICK_SIDE_PANEL_CHAT)->wait(0.5)->click(SIDE_PANEL_HISTORY)->assertPresent('[data-history-row][aria-current]'),
        'favorite folder picker' => $page->click('.fi-record-rail-actions [aria-label="Actions"], .fi-record-rail-actions .fi-dropdown-trigger >> nth=0')->click('.fi-dropdown-panel:visible .fi-dropdown-list-item:has-text("'.__('favorites.actions.move').'")')->wait(0.4),
        'favorite row folder picker' => $page->click('[data-favorite-kind="record"] button[aria-label$=" options"]')->click('.fi-sidebar-favorite-menu button[aria-haspopup=menu]')->wait(0.4),
    };

    $page->hover('.fi-sidebar-nav .fi-sidebar-item-btn >> nth=0');

    expect($page->script(currentItem($current, $other)))->toBe([
        'check' => 16,
        'trailing' => true,
        'fill' => 'rgba(0, 0, 0, 0)',
        'sameText' => true,
        'otherCheck' => false,
    ]);
    $page->assertNoJavaScriptErrors();
})->with(['views', 'sort chooser', 'column header', 'board grouped by', 'board lanes', 'filter group', 'chat model picker', 'chat history', 'favorite folder picker', 'favorite row folder picker']);

it('keeps the chat model picker below the window top and scrolls only its list', function (): void {
    $page = visitAs($this->user, "/app/{$this->workspace->slug}", 1440, 220);

    $page->click('[data-chat-context="dashboard"] [data-model-picker] > button')
        ->assertVisible('[data-chat-context="dashboard"] [data-model-menu]');

    expect($page->script(<<<'JS'
        (() => {
            const panel = document.querySelector('[data-chat-context="dashboard"] [data-model-menu]');
            const list = panel.querySelector('[data-model-options]');

            return {
                top: panel.getBoundingClientRect().top >= 16,
                height: panel.getBoundingClientRect().height <= 448,
                listScrolls: list.scrollHeight > list.clientHeight,
                panelScrolls: panel.scrollHeight > panel.clientHeight + 1,
            };
        })()
        JS))->toBe(['top' => true, 'height' => true, 'listScrolls' => true, 'panelScrolls' => false]);
    $page->assertNoJavaScriptErrors();
});

it('draws the board view settings with the shared row, icon and corner spec', function (string $path): void {
    $page = visitAs($this->user, "/app/{$this->workspace->slug}/{$path}", 1440, 900)
        ->click('.fi-view-settings-trigger')
        ->assertVisible('[data-board-view-settings]');

    expect($page->script(menuMetrics('[data-board-view-settings]', '.fi-ta-views-row', '.fi-ta-views-row-actions svg')))->toBe([
        'rows' => [32],
        'pitch' => [32],
        'icons' => [16],
        'panelRadius' => '10px',
        'rowRadius' => ['6px'],
    ]);
    $page->assertNoJavaScriptErrors();
})->with(['tasks/board', 'opportunities/board']);

it('keeps the board view settings above the window edge', function (array $steps, string $list, bool $listScrolls): void {
    $page = visitAs($this->user, "/app/{$this->workspace->slug}/opportunities/board", 1440, 320);

    foreach ($steps as $step) {
        $page->click($step);
    }

    $page->assertVisible('[data-board-view-settings]');

    expect($page->script(menuRoom('[data-board-view-settings]', $list)))->toBe([
        'height' => true,
        'bottom' => true,
        'listScrolls' => $listScrolls,
        'panelScrolls' => false,
    ]);
    $page->assertNoJavaScriptErrors();
})->with([
    'main panel' => [['.fi-view-settings-trigger'], '.fi-board-attributes-scroll', true],
    'add attribute panel' => [['.fi-view-settings-trigger', '[data-board-add-attribute]'], '[data-board-panel="add"] .fi-view-settings-scroll', true],
]);

it('keeps the board stage menu above the window edge', function (): void {
    $page = visitAs($this->user, "/app/{$this->workspace->slug}/opportunities/board", 1440, 320)
        ->click('[data-column-root] .ff-column-heading >> nth=1')
        ->assertVisible('.ff-column-menu > .fi-dropdown-panel:not([style*="display: none"])');

    expect($page->script(menuRoom('.ff-column-menu > .fi-dropdown-panel:not([style*="display: none"])', '.fi-dropdown-list')))->toMatchArray([
        'height' => true,
        'bottom' => true,
        'panelScrolls' => false,
    ]);
    $page->assertNoJavaScriptErrors();
});

it('shows a menu action spinner while the action loads and hides it at rest', function (): void {
    $spinner = "[...document.querySelectorAll('.fi-header .fi-dropdown-panel .fi-loading-indicator')].find((indicator) => indicator.closest('.fi-dropdown-panel').getClientRects().length > 0)";

    $page = visitAs($this->user, "/app/{$this->workspace->slug}/companies", 1440, 900)
        ->click('.fi-header button.fi-ac-btn-group:visible')
        ->assertScript("getComputedStyle({$spinner}).display", 'none');

    $page->script("{$spinner}.classList.add('fi-loading')");

    $page->assertScript("getComputedStyle({$spinner}).display !== 'none'", true)
        ->assertNoJavaScriptErrors();
});

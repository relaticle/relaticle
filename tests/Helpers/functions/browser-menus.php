<?php

declare(strict_types=1);

use App\Actions\CustomAttributes\CreateCustomAttribute;
use App\Data\TableStateData;
use App\Enums\CrmEntity;
use App\Models\Company;
use App\Models\SavedView;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Illuminate\Support\Facades\DB;
use Pest\Browser\Api\AwaitableWebpage;
use Tests\Helpers\WorkspaceCustomAttribute;

const OPEN_MENUS = ':is([data-slot="popover-content"], [data-slot="dropdown-menu-content"], [data-slot="dropdown-menu-sub-content"])[data-open]';

const LAST_MENU = '[...document.querySelectorAll(`'.OPEN_MENUS.'`)].at(-1)';

const MENU_ITEMS = '[data-panel-item], [role^=menuitem], [role=option], [role=switch]';

const SWITCH_VIEW = 'internal:role=button[name=/, switch view$/]';

const VIEW_SETTINGS = '[data-view-settings]';

const IMPORT_AND_EXPORT = 'internal:role=button[name="Import / Export"s]';

const CREATED_AT_MENU = 'th[data-column="created_at"] [data-column-menu-trigger]';

const FILLED_DOMAIN = 'td[data-column="custom_attributes.domains"] a >> nth=0';

const SIDE_PANEL_HISTORY = '[data-chat-side-panel] button[aria-label="View history"]';

const SIDE_PANEL_ACTIONS = '[data-chat-side-panel] button[aria-label="Chat actions"]';

const PICK_SIDE_PANEL_CHAT = '[data-history-menu] [data-history-row] >> internal:has-text="Acme onboarding"i';

function menusWorkspace(User $user): Workspace
{
    $workspace = $user->ownedWorkspaces()->first();
    $companies = Company::factory()->recycle([$user, $workspace])->count(3)->create();

    resolve(CurrentWorkspace::class)->within($workspace, fn (): mixed => $companies->last()->saveCustomAttributes(['domains' => ['birch.test']]));
    hideListColumns($user, $workspace, CrmEntity::Company, 'custom_attributes.linkedin');

    foreach (['Hot leads', 'Renewals'] as $name) {
        SavedView::factory()->for($user)->for($workspace)->create(['name' => $name, 'state' => new TableStateData(sort: 'name:desc')]);
    }

    foreach (['menus-acme' => 'Acme onboarding', 'menus-birch' => 'Birch renewal'] as $id => $title) {
        DB::table('agent_conversations')->insert([
            'id' => $id,
            'participant_type' => 'user',
            'participant_id' => $user->getKey(),
            'workspace_id' => $workspace->getKey(),
            'title' => $title,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    favoriteFor($user, $workspace, $companies->first(), 1, favoriteFolderFor($user, $workspace, 'Q4 renewals', 1));

    return $workspace;
}

function menuMetrics(string $icons = 'svg'): string
{
    $menu = LAST_MENU;
    $items = MENU_ITEMS;

    return <<<JS
        (() => {
            const panel = {$menu};
            const visible = (element) => element.checkVisibility();
            const unique = (values) => [...new Set(values)].sort((a, b) => a - b);
            const rowOf = (item) => item.closest('[data-drag-key], [data-column-pinned], label') ?? (item.matches('[role=switch]') ? item.parentElement.parentElement : item);
            const rows = [...new Set([...panel.querySelectorAll('{$items}')].filter(visible).map(rowOf))];

            return {
                rows: unique(rows.map((row) => Math.round(row.getBoundingClientRect().height))),
                pitch: unique(rows.slice(1).map((row, index) => [row, rows[index]]).filter(([row, previous]) => row.previousElementSibling === previous).map(([row, previous]) => Math.round(row.getBoundingClientRect().top - previous.getBoundingClientRect().top))),
                icons: unique(rows.flatMap((row) => [...row.querySelectorAll('{$icons}')]).filter(visible).map((icon) => Math.round(icon.getBoundingClientRect().width))),
                panelRadius: getComputedStyle(panel).borderRadius,
                rowRadius: [...new Set(rows.map((row) => getComputedStyle(row).borderRadius))],
            };
        })()
        JS;
}

function menuRoom(): string
{
    $menu = LAST_MENU;

    return <<<JS
        (() => {
            const panel = {$menu};
            const box = panel.getBoundingClientRect();

            return {
                height: box.height <= 448,
                top: box.top >= 16,
                bottom: box.bottom <= innerHeight - 16,
                listScrolls: [...panel.querySelectorAll('*')].some((part) => ['auto', 'scroll'].includes(getComputedStyle(part).overflowY) && part.scrollHeight > part.clientHeight),
                panelScrolls: panel.scrollHeight > panel.clientHeight + 1,
            };
        })()
        JS;
}

/**
 * @param  array<int, string|Closure>  $steps
 */
function openMenuBy(AwaitableWebpage $page, array $steps, ?string $holds = null): AwaitableWebpage
{
    foreach ($steps as $step) {
        $step instanceof Closure ? $step($page) : $page->click($step);
    }

    $menu = LAST_MENU;
    $page->assertScript("{$menu} !== undefined", true);

    if ($holds !== null) {
        $page->assertScript("{$menu}?.innerText.includes(".json_encode($holds).') ?? false', true);
    }

    return $page->wait(0.3);
}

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

function nameFilter(): string
{
    return companiesFilterQuery(companiesRules([['field' => 'name', 'condition' => 'contains', 'value' => 'chip']]));
}

function regionFilter(User $user): string
{
    companyAttribute($user, 'region', 'Region', 'select', array_map(static fn (int $number): string => "Region {$number}", range(1, 14)));
    $region = WorkspaceCustomAttribute::byCode($user->currentWorkspace->getKey(), 'company', 'region');

    return companiesFilterQuery(companiesRules([['field' => 'custom_attributes.region', 'condition' => 'is_any_of', 'value' => [companyAttributeOption($region, 'Region 1')]]]));
}

/**
 * @param  list<string>  $targets
 */
function holdLook(array $targets, string $trigger): string
{
    [$selectors, $trigger] = [json_encode($targets), json_encode($trigger)];

    return <<<JS
        (() => {
            const canvas = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
            const asRgb = (color) => {
                canvas.clearRect(0, 0, 1, 1);
                canvas.fillStyle = color;
                canvas.fillRect(0, 0, 1, 1);
                const [red, green, blue, alpha] = canvas.getImageData(0, 0, 1, 1).data;

                return `rgb(\${red} \${green} \${blue} / \${(alpha / 255).toFixed(2)})`;
            };
            const painted = (value) => value.replace(/[a-z]+\([^()]*\)/g, asRgb);

            return Object.fromEntries({$selectors}.map((selector) => {
                const [base, pseudo] = selector.split('::');
                const element = [...document.querySelectorAll(base)].find((candidate) => candidate.checkVisibility());
                const style = getComputedStyle(element, pseudo ? `::\${pseudo}` : null);
                const opacity = selector === {$trigger} ? '' : style.opacity;

                return [selector, [style.backgroundColor, style.color, style.boxShadow, style.borderRightColor].map(painted).concat(opacity, pseudo ? style.width : '').join(' | ')];
            }));
        })()
        JS;
}

function movePointerAway(AwaitableWebpage $page): AwaitableWebpage
{
    $page->page()->locator('body')->hover(['force' => true, 'position' => ['x' => 720, 'y' => 24]]);

    return $page->wait(0.4);
}

/**
 * @param  list<string>  $extras
 */
function expectHoverHeldWhileOpen(AwaitableWebpage $page, string $item, string $trigger, array $extras = [], bool $dark = false): void
{
    if ($dark) {
        $page->script('document.documentElement.classList.add("dark")');
    }

    $targets = array_values(array_unique([$item, $trigger, ...$extras]));

    $page->hover($item)->hover($trigger);
    $hoveredTrigger = $page->wait(0.4)->script(holdLook([$trigger], $trigger))[$trigger];
    $hovered = $page->hover($item)->wait(0.4)->script(holdLook($targets, $trigger));
    $hovered[$trigger] = $hoveredTrigger;

    expect(movePointerAway($page)->script(holdLook($targets, $trigger)))->not->toBe($hovered);

    $page->click($trigger)->assertAttribute($trigger, 'aria-expanded', 'true');

    expect(movePointerAway($page)->script(holdLook($targets, $trigger)))->toBe($hovered);
}

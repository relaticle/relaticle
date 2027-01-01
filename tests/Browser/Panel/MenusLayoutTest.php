<?php

declare(strict_types=1);

use App\Models\Favorite;
use App\Models\SavedView;
use App\Models\User;

beforeEach(function (): void {
    $this->withVite();
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = menusWorkspace($this->user);
});

it('draws one keyboard focus ring on a header trigger, the filter button, a chip part and a column header', function (): void {
    $page = visitAs($this->user, "/app/{$this->workspace->slug}/companies".nameFilter(), 1440, 900)
        ->assertVisible('[data-filter-segment="field"]')
        ->keys(VIEW_SETTINGS, 'Tab');

    $rings = [];

    foreach ([
        'view switcher' => 'button[aria-label$=", switch view"]',
        'view settings' => VIEW_SETTINGS,
        'add filter' => '[data-filter-add]',
        'sort' => 'button[aria-label="Sort"]',
        'chip part' => '[data-filter-segment="field"]',
        'column header' => CREATED_AT_MENU,
    ] as $name => $control) {
        $page->script("document.querySelector(`{$control}`).focus()");
        $page->wait(0.3)->assertScript('document.activeElement.matches(":focus-visible")', true);
        $rings[$name] = $page->script('[...getComputedStyle(document.activeElement).boxShadow.matchAll(/([a-z]+\([^)]*\)) 0px 0px 0px (\d+)px/g)].filter(([, , width]) => width !== "0").map(([, color, width]) => `${width}px ${color}`).join(", ")');
    }

    expect($rings['add filter'])->toStartWith('2px ')
        ->and(array_diff($rings, [$rings['add filter']]))->toBe([]);

    $page->assertNoJavaScriptErrors();
});

const MENU_RULES = ':is([data-slot="dropdown-menu-separator"], div[aria-hidden="true"]:empty)';

it('keeps a 4px gap on each side of a rule between menu groups', function (string $open): void {
    $page = visitAs($this->user, "/app/{$this->workspace->slug}/companies", 1440, 900);
    [$menu, $items, $rules] = [LAST_MENU, MENU_ITEMS, MENU_RULES];

    expect(openMenuBy($page, [$open])->script(<<<JS
        (() => {
            const box = (element) => element.getBoundingClientRect();
            const visible = (element) => element.checkVisibility();
            const items = [...{$menu}.querySelectorAll('{$items}')].filter(visible).map(box);
            const rules = [...{$menu}.querySelectorAll('{$rules}')].filter(visible).map(box);

            return {
                rules: rules.length > 1,
                thin: rules.every(({ height }) => height === 1),
                gaps: [...new Set(rules.flatMap((rule) => {
                    const above = items.filter(({ bottom }) => bottom <= rule.top).map(({ bottom }) => rule.top - bottom);
                    const below = items.filter(({ top }) => top >= rule.bottom).map(({ top }) => top - rule.bottom);

                    return [above, below].filter((side) => side.length > 0).map((side) => Math.round(Math.min(...side)));
                }))],
            };
        })()
        JS))->toBe(['rules' => true, 'thin' => true, 'gaps' => [4]]);

    $page->assertNoJavaScriptErrors();
})->with([
    'user menu' => [byRole('button', 'User menu')],
    'column header' => [CREATED_AT_MENU],
]);

it('draws a rule only between the groups a menu shows', function (array $steps, string $holds): void {
    $page = visitAs($this->user, "/app/{$this->workspace->slug}/companies", 1440, 900);
    [$menu, $rules] = [LAST_MENU, MENU_RULES];

    $parts = openMenuBy($page, $steps, $holds)->script("[...{$menu}.children].filter((part) => part.checkVisibility()).map((part) => part.matches('{$rules}') ? 'rule' : 'group')");

    expect($parts)->not->toBeEmpty()
        ->and($parts[0])->toBe('group')
        ->and(last($parts))->toBe('group')
        ->and(implode(' ', $parts))->not->toContain('rule rule');

    $page->assertNoJavaScriptErrors();
})->with([
    'view settings on a column that cannot hide' => [[VIEW_SETTINGS, '[role=group][aria-label="View settings"] [data-row-menu] >> nth=0'], 'Edit'],
    'views on the default list' => [[SWITCH_VIEW, '[data-view-actions] >> nth=0'], 'Move down'],
    'column header that cannot sort' => [['th[data-column="custom_attributes.domains"] [data-column-menu-trigger]'], 'Pin'],
]);

it('keeps a long menu above the window edge and scrolls only its list', function (string $path, array $steps, string $holds, int $height = 320): void {
    foreach (range(1, 8) as $index) {
        SavedView::factory()->for($this->user)->for($this->workspace)->create(['name' => "Pipeline {$index}"]);
    }

    $page = visitAs($this->user, "/app/{$this->workspace->slug}/{$path}", 1440, $height);

    expect(openMenuBy($page, $steps, $holds)->script(menuRoom()))->toBe([
        'height' => true,
        'top' => true,
        'bottom' => true,
        'listScrolls' => true,
        'panelScrolls' => false,
    ]);
    $page->assertNoJavaScriptErrors();
})->with([
    'views' => ['companies', [SWITCH_VIEW], 'Create new view'],
    'view settings' => ['companies', [VIEW_SETTINGS], 'Add attribute to view', 240],
    'add column' => ['companies', [byRole('button', 'Add column'), 'internal:role=button[name="Create new attribute"s]'], 'Number'],
    'filter field picker' => ['companies', ['[data-filter-add]'], 'Deleted records'],
    'filter chip value checklist' => [fn (): string => 'companies'.regionFilter($this->user), ['[data-filter-segment="value"]'], 'Region 14'],
    'board view settings' => ['opportunities/board', [VIEW_SETTINGS], 'Grouped by'],
    'board add attribute' => ['opportunities/board', [VIEW_SETTINGS, '[data-board-setting="add"]'], 'Created By', 200],
]);

it('keeps the board stage menu above the window edge', function (): void {
    $page = visitAs($this->user, "/app/{$this->workspace->slug}/opportunities/board", 1440, 320);

    expect(openMenuBy($page, ['[data-board] [data-column-handle] >> nth=1'], 'Collapse')->script(menuRoom()))->toMatchArray([
        'height' => true,
        'bottom' => true,
        'panelScrolls' => false,
    ]);
    $page->assertNoJavaScriptErrors();
});

it('keeps the chat model picker below the window top and scrolls only its list', function (): void {
    $page = visitAs($this->user, "/app/{$this->workspace->slug}", 1440, 170);

    expect(openMenuBy($page, ['[data-model-picker]'], 'Auto')->script(menuRoom()))->toMatchArray([
        'height' => true,
        'top' => true,
        'listScrolls' => true,
        'panelScrolls' => false,
    ]);
    $page->assertNoJavaScriptErrors();
});

it('marks the current item with a trailing check and no fill', function (string $path, array $steps, string $current, bool $isModal = false): void {
    if ($path === 'opportunities/board') {
        addBoardChoiceField($this->user);
    }

    $page = openMenuBy(visitAs($this->user, rtrim("/app/{$this->workspace->slug}/{$path}", '/'), 1440, 900), $steps, $current);

    if (! $isModal) {
        $page->hover('[data-slot="topbar"]')->wait(0.3);
    }

    [$menu, $current] = [LAST_MENU, json_encode($current)];

    expect($page->script(<<<JS
        (() => {
            const items = [...{$menu}.querySelectorAll('[role^=menuitem], [role=option], [data-history-row]')].filter((item) => item.checkVisibility() && !item.matches('[aria-disabled=true], :disabled, [aria-haspopup]'));
            const checkOf = (item) => [...item.querySelectorAll('svg')].map((icon) => icon.getBoundingClientRect()).find((icon) => icon.width > 0 && icon.left > item.getBoundingClientRect().left + item.getBoundingClientRect().width / 2);
            const current = items.find((item) => item.innerText.trim() === {$current});
            const other = items.find((item) => item !== current && item.getAttribute('role') === current.getAttribute('role'));
            const check = checkOf(current);
            const fills = [current, current.closest('[data-drag-key]')].filter(Boolean).map((element) => getComputedStyle(element).backgroundColor);

            return {
                check: check ? Math.round(check.width) : 0,
                trailing: check !== undefined && check.right > current.getBoundingClientRect().right - 16,
                fill: [...new Set(fills)],
                sameText: getComputedStyle(current).color === getComputedStyle(other).color,
                otherCheck: checkOf(other) !== undefined,
            };
        })()
        JS))->toBe([
        'check' => 16,
        'trailing' => true,
        'fill' => ['rgba(0, 0, 0, 0)'],
        'sameText' => true,
        'otherCheck' => false,
    ]);
    $page->assertNoJavaScriptErrors();
})->with([
    'views' => ['companies', [SWITCH_VIEW], 'All companies'],
    'sort chooser' => ['companies?sort=created_at:asc', ['internal:role=button[name=/^Sorted by/]', '[data-sort-field]'], 'Creation Date'],
    'column header' => ['companies?sort=created_at:asc', [CREATED_AT_MENU], 'Sort ascending'],
    'board grouped by' => ['opportunities/board', [VIEW_SETTINGS, '[data-board-setting="field"]'], 'Stage'],
    'board lanes' => ['opportunities/board', [VIEW_SETTINGS, '[data-board-setting="lanes"]'], 'No lanes'],
    'filter group' => ['tasks', ['[data-filter-group]', byRole('menuitemradio', 'Priority')], 'Priority'],
    'chat model picker' => ['', ['[data-model-picker]'], 'Auto'],
    'chat history' => ['companies', [byRole('button', 'Ask Rela'), SIDE_PANEL_HISTORY, PICK_SIDE_PANEL_CHAT, SIDE_PANEL_HISTORY], 'Acme onboarding'],
    'favorite folder picker' => [fn (): string => 'companies/'.Favorite::query()->withoutGlobalScopes()->whereNotNull('record_id')->sole()->record_id, [byRole('button', 'Actions'), byRole('menuitem', 'Move favorite to')], 'Q4 renewals', true],
    'favorite row folder picker' => ['companies', ['[data-favorite-kind="record"] button[aria-haspopup=menu]', byRole('menuitem', 'Move favorite to')], 'Q4 renewals', true],
]);

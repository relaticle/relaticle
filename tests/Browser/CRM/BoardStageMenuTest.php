<?php

declare(strict_types=1);

use App\Enums\CrmEntity;
use App\Enums\OptionColor;
use App\Models\CustomAttributeOption;
use App\Models\Task;
use App\Models\User;
use App\Web\Boards\Controllers\BoardColumnController;
use Pest\Browser\Api\AwaitableWebpage;

mutates(BoardColumnController::class);
pest()->group('webkit');

const LAST_BOARD_COLUMN = '[...document.querySelectorAll("[data-board] [data-column]")].at(-1)?.textContent.includes("Escalated") === true';

function stageNoun(CrmEntity $entity): string
{
    return $entity === CrmEntity::Task ? 'status' : 'stage';
}

function stageNameInput(CrmEntity $entity): string
{
    return byRole('textbox', 'Name of this '.stageNoun($entity));
}

function openStageColors(AwaitableWebpage $page, CrmEntity $entity): AwaitableWebpage
{
    return $page->click(byRole('button', 'Change the color of this '.stageNoun($entity)))->assertVisible(byRole('radiogroup', 'Column color'));
}

function waitForStage(AwaitableWebpage $page, string $id, Closure $reads, mixed $expected): void
{
    waitForPage($page, fn (): bool => $reads(boardStage($id)) === $expected);

    expect($reads(boardStage($id)))->toBe($expected);
}

it('opens the stage menu on a header click, renames on Enter and recolors from the swatch grid', function (string $model, string $fieldCode, string $path, CrmEntity $entity): void {
    $user = User::factory()->withWorkspace()->create();
    $id = boardStageOptionIds($model, $fieldCode)[1];
    $name = fn (CustomAttributeOption $option): string => $option->name;

    $page = openStageMenu(openBoard($user, $path), $id);

    $page->fill(stageNameInput($entity), 'Discovery')->keys(stageNameInput($entity), 'Tab');
    waitForStage($page, $id, $name, 'Discovery');
    $page->assertSeeIn(boardHeading($id), 'Discovery');

    $page->fill(stageNameInput($entity), 'Discovery call')->keys(stageNameInput($entity), 'Enter');
    waitForStage($page, $id, $name, 'Discovery call');
    $page->assertSeeIn(boardHeading($id), 'Discovery call')
        ->assertMissing('[data-slot="toast"][data-type="error"]');

    openStageColors(openStageMenu($page, $id), $entity)
        ->click(byRole('radio', 'Set color to '.OptionColor::Pink->label()));
    waitForStage($page, $id, fn (CustomAttributeOption $option): ?string => $option->settings->color, OptionColor::Pink->value);

    $page->assertNoJavaScriptErrors();
})->with('stage order boards');

it('moves focus into the swatch grid when the stage menu dot opens it, so arrow keys recolor', function (string $model, string $fieldCode, string $path, CrmEntity $entity): void {
    $user = User::factory()->withWorkspace()->create();
    $id = boardStageOptionIds($model, $fieldCode)[1];
    $colors = OptionColor::cases();
    $next = $colors[(array_search(boardStage($id)->settings->color, array_column($colors, 'value'), true) + 1) % count($colors)];

    $page = openStageColors(openStageMenu(openBoard($user, $path), $id), $entity)
        ->assertScript('document.activeElement?.getAttribute("role") === "radio" && document.activeElement.getAttribute("aria-checked") === "true"', true)
        ->keys('[role=radio][aria-checked=true]', 'ArrowRight')
        ->assertScript('document.activeElement.getAttribute("aria-label")', 'Set color to '.$next->label())
        ->keys(byRole('radio', 'Set color to '.$next->label()), 'Enter');
    waitForStage($page, $id, fn (CustomAttributeOption $option): ?string => $option->settings->color, $next->value);

    $page->assertNoJavaScriptErrors();
})->with('stage order boards');

it('keeps the stage open and its menu up on a double-click on its header, with the name focused', function (string $model, string $fieldCode, string $path, CrmEntity $entity): void {
    $user = User::factory()->withWorkspace()->create();
    $id = boardStageOptionIds($model, $fieldCode)[1];

    $page = openBoard($user, $path);

    $page->page()->locator(boardHeading($id))->dblclick();
    $page->wait(1)
        ->assertVisible(byRole('dialog', boardStage($id)->name))
        ->assertScript('document.activeElement.getAttribute("aria-label")', 'Name of this '.stageNoun($entity))
        ->assertScript(COLLAPSED_COLUMN_IDS, [])
        ->assertNoJavaScriptErrors();

    expect(storedBoardState($user, $entity)?->collapsedColumns ?? [])->toBe([]);
})->with('stage order boards');

it('selects a word on a double-click in the stage name input and does not collapse the column', function (string $model, string $fieldCode, string $path, CrmEntity $entity): void {
    $user = User::factory()->withWorkspace()->create();
    $id = boardStageOptionIds($model, $fieldCode)[1];

    $page = openStageMenu(openBoard($user, $path), $id)->fill(stageNameInput($entity), 'Warm lead');

    $page->page()->locator(stageNameInput($entity))->dblclick(['position' => ['x' => 8, 'y' => 8]]);
    $page->wait(1)
        ->assertScript('getSelection().toString().trim()', 'Warm')
        ->assertScript(COLLAPSED_COLUMN_IDS, [])
        ->assertNoJavaScriptErrors();

    expect(storedBoardState($user, $entity)?->collapsedColumns ?? [])->toBe([]);
})->with('stage order boards');

it('draws the swatches as rounded tiles on the dropdown surface in light and dark', function (string $model, string $fieldCode, string $path, CrmEntity $entity): void {
    $user = User::factory()->withWorkspace()->create();
    $id = boardStageOptionIds($model, $fieldCode)[1];
    $surface = '(() => { const grid = document.querySelector("[role=radiogroup]"); return ["rgba(0, 0, 0, 0)", getComputedStyle(grid.closest("[role=dialog]")).backgroundColor].includes(getComputedStyle(grid).backgroundColor); })()';

    $page = openStageColors(openStageMenu(openBoard($user, $path), $id), $entity)
        ->assertScript('(() => { const tiles = [...document.querySelectorAll("[role=radiogroup] [role=radio]")]; return [...new Set(tiles.map((tile) => [Math.round(tile.getBoundingClientRect().height), parseFloat(getComputedStyle(tile).borderTopLeftRadius)].join()))]; })()', ['32,6'])
        ->assertScript('(() => { const menu = document.querySelector("[role=radiogroup]").closest("[role=dialog]"); return menu.scrollWidth <= menu.clientWidth; })()', true)
        ->assertScript($surface, true);

    $page->script('document.documentElement.classList.add("dark")');
    $page->assertScript($surface, true)
        ->assertNoJavaScriptErrors();
})->with('stage order boards');

it('deletes a stage from its menu after the confirmation shows the card count', function (string $model, string $fieldCode, string $path, CrmEntity $entity): void {
    $user = User::factory()->withWorkspace()->create();
    $id = boardStageOptionIds($model, $fieldCode)[1];
    $name = boardStage($id)->name;
    $noun = stageNoun($entity);

    boardRecord($user, $model, $fieldCode, $id);
    boardRecord($user, $model, $fieldCode, $id);

    openStageMenu(openBoard($user, $path), $id)
        ->click(stageMenu($name, byRole('button', "Delete {$noun}")))
        ->assertSeeIn('[role=alertdialog]', '2 '.($model === Task::class ? 'tasks' : 'opportunities')." will have no {$noun}")
        ->click('[role=alertdialog] >> '.byRole('button', 'Delete'))
        ->assertMissing(boardHeading($id))
        ->assertNoJavaScriptErrors();

    expect(CustomAttributeOption::query()->withoutGlobalScopes()->find($id))->toBeNull();
})->with('stage order boards');

it('adds a stage from the tile after the last column and shows a taken name under the input', function (string $model, string $fieldCode, string $path): void {
    $user = User::factory()->withWorkspace()->create();
    $taken = boardStage(boardStageOptionIds($model, $fieldCode)[0])->name;

    openBoard($user, $path)
        ->click('[data-new-column]')
        ->fill('[data-new-column-name]', $taken)
        ->keys('[data-new-column-name]', 'Enter')
        ->assertVisible('form [role=alert]')
        ->assertScript('document.querySelector("form [role=alert]").getBoundingClientRect().top >= document.querySelector("[data-new-column-name]").getBoundingClientRect().bottom', true)
        ->fill('[data-new-column-name]', 'Escalated')
        ->keys('[data-new-column-name]', 'Enter')
        ->assertScript(LAST_BOARD_COLUMN, true)
        ->assertNoJavaScriptErrors();

    expect(CustomAttributeOption::query()->withoutGlobalScopes()->where('name', 'Escalated')->count())->toBe(1);
})->with('stage order boards');

it('adds a stage in the color picked in its form, focused on open with gray selected', function (string $model, string $fieldCode, string $path): void {
    $user = User::factory()->withWorkspace()->create();
    $dot = '(() => { const [red, green, blue] = getComputedStyle(document.querySelector("form [data-color-dot]").firstElementChild).backgroundColor.match(/\d+/g); return "#" + [red, green, blue].map((part) => Number(part).toString(16).padStart(2, "0")).join(""); })()';

    openBoard($user, $path)
        ->click('[data-new-column]')
        ->assertScript('document.activeElement === document.querySelector("[data-new-column-name]")', true)
        ->click('form [data-color-dot]')
        ->assertScript('document.querySelector("form [role=radio][aria-checked=true]").getAttribute("aria-label")', 'Set color to '.OptionColor::Gray->label())
        ->click(byRole('radio', 'Set color to '.OptionColor::Blue->label()))
        ->assertScript($dot, OptionColor::Blue->value)
        ->fill('[data-new-column-name]', 'Escalated')
        ->keys('[data-new-column-name]', 'Enter')
        ->assertScript(LAST_BOARD_COLUMN, true)
        ->assertNoJavaScriptErrors();

    expect(CustomAttributeOption::query()->withoutGlobalScopes()->where('name', 'Escalated')->sole()->settings->color)->toBe(OptionColor::Blue->value);
})->with('stage order boards');

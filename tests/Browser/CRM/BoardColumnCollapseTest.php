<?php

declare(strict_types=1);

use App\Domain\Boards\Actions\MoveCard;
use App\Enums\CrmEntity;
use App\Enums\CustomAttributes\OpportunityField;
use App\Enums\CustomAttributes\TaskField;
use App\Models\Opportunity;
use App\Models\Task;
use App\Models\User;
use App\Web\Boards\Controllers\BoardColumnCollapseController;
use App\Web\Boards\Controllers\BoardColumnOrderController;
use Pest\Browser\Api\AwaitableWebpage;

mutates(BoardColumnCollapseController::class, BoardColumnOrderController::class, MoveCard::class);
pest()->group('webkit');

dataset('lane boards', [
    'tasks' => [Task::class, TaskField::STATUS->value, 'tasks/board', CrmEntity::Task, 'Assignee'],
    'opportunities' => [Opportunity::class, OpportunityField::STAGE->value, 'opportunities/board', CrmEntity::Opportunity, 'Company'],
]);

/**
 * @param  list<string>  $expected
 */
function waitForCollapsed(AwaitableWebpage $page, User $user, CrmEntity $entity, array $expected): void
{
    $page->assertScript(COLLAPSED_COLUMN_IDS, $expected);
    waitForPage($page, fn (): bool => collect(storedBoardState($user, $entity)?->collapsedColumns)->sort()->values()->all() === collect($expected)->sort()->values()->all());

    expect(storedBoardState($user, $entity)?->collapsedColumns)->toEqualCanonicalizing($expected);
}

it('collapses every column from the bar and expands them again, flat and with lanes, and keeps it after a reload', function (string $model, string $fieldCode, string $path, CrmEntity $entity, string $lanes): void {
    $user = User::factory()->withWorkspace()->create();
    $ids = boardStageOptionIds($model, $fieldCode);
    boardRecord($user, $model, $fieldCode, $ids[0]);

    $page = openBoard($user, $path)->assertScript(COLLAPSED_COLUMN_IDS, []);

    pressLayout($page, 'Collapsed columns')->assertScript(COLLAPSED_COLUMN_IDS, $ids);
    waitForPage($page, fn (): bool => storedBoardState($user, $entity)?->columnsCollapsed === true);
    expect(storedBoardState($user, $entity)?->columnsCollapsed)->toBeTrue();

    $page->navigate("/app/{$user->currentWorkspace->slug}/{$path}")->assertScript(COLLAPSED_COLUMN_IDS, $ids);

    pressLayout($page, 'Expanded columns')->assertScript(COLLAPSED_COLUMN_IDS, []);
    waitForPage($page, fn (): bool => storedBoardState($user, $entity)?->columnsCollapsed === false);
    expect(storedBoardState($user, $entity)?->columnsCollapsed)->toBeFalse();

    groupBoardIntoLanes($page, $lanes);

    pressLayout($page, 'Collapsed columns')->assertScript(COLLAPSED_COLUMN_IDS, $ids);
    pressLayout($page, 'Expanded columns')->assertScript(COLLAPSED_COLUMN_IDS, [])
        ->assertNoJavaScriptErrors();
})->with('lane boards');

it('collapses a stage from its header menu and expands it by clicking its rail, flat and with lanes', function (string $model, string $fieldCode, string $path, CrmEntity $entity, string $lanes): void {
    $user = User::factory()->withWorkspace()->create();
    $ids = boardStageOptionIds($model, $fieldCode);
    boardRecord($user, $model, $fieldCode, $ids[0]);

    $page = openBoard($user, $path);

    collapseStageFromMenu($page, $ids[0]);
    waitForCollapsed($page, $user, $entity, [$ids[0]]);
    $page->click(boardHeading($ids[0]));
    waitForCollapsed($page, $user, $entity, []);

    groupBoardIntoLanes($page, $lanes);

    collapseStageFromMenu($page, $ids[0]);
    waitForCollapsed($page, $user, $entity, [$ids[0]]);
    $page->click(boardHeading($ids[0]));
    waitForCollapsed($page, $user, $entity, []);

    $page->assertNoJavaScriptErrors();
})->with('lane boards');

it('collapses a stage on a double-click in its empty space, flat and with lanes', function (string $model, string $fieldCode, string $path, CrmEntity $entity, string $lanes): void {
    $user = User::factory()->withWorkspace()->create();
    $ids = boardStageOptionIds($model, $fieldCode);
    boardRecord($user, $model, $fieldCode, $ids[0]);

    $page = openBoard($user, $path);

    $page->page()->locator(boardCell($ids[1]))->dblclick();
    waitForCollapsed($page, $user, $entity, [$ids[1]]);
    $page->click(boardHeading($ids[1]));
    waitForCollapsed($page, $user, $entity, []);

    groupBoardIntoLanes($page, $lanes);

    $page->page()->locator(boardCell($ids[1]))->first()->dblclick();
    waitForCollapsed($page, $user, $entity, [$ids[1]]);

    $page->assertNoJavaScriptErrors();
})->with('lane boards');

it('opens one column out of collapse all on a double-click and switches the bar to expanded', function (string $model, string $fieldCode, string $path, CrmEntity $entity): void {
    $user = User::factory()->withWorkspace()->create();
    $ids = boardStageOptionIds($model, $fieldCode);
    $others = array_values(array_diff($ids, [$ids[1]]));

    $page = openBoard($user, $path);
    pressLayout($page, 'Collapsed columns')->assertScript(COLLAPSED_COLUMN_IDS, $ids);

    $page->page()->locator(boardHeading($ids[1]))->dblclick();
    $page->assertAttribute(byRole('button', 'Expanded columns'), 'aria-pressed', 'true')->wait(1);

    expect($page->script(COLLAPSED_COLUMN_IDS))->toBe($others)
        ->and(storedBoardState($user, $entity)->collapsedColumns)->toEqualCanonicalizing($others);
    $page->assertNoJavaScriptErrors();
})->with('stage order boards');

it('opens only the clicked column out of collapse all on a single click', function (string $model, string $fieldCode, string $path, CrmEntity $entity): void {
    $user = User::factory()->withWorkspace()->create();
    $ids = boardStageOptionIds($model, $fieldCode);

    $page = openBoard($user, $path);
    pressLayout($page, 'Collapsed columns')->assertScript(COLLAPSED_COLUMN_IDS, $ids);

    $page->click(boardHeading($ids[1]));
    waitForCollapsed($page, $user, $entity, array_values(array_diff($ids, [$ids[1]])));

    $page->assertAttribute(byRole('button', 'Expanded columns'), 'aria-pressed', 'true')
        ->assertNoJavaScriptErrors();

    expect(storedBoardState($user, $entity)->columnsCollapsed)->toBeFalse();
})->with('stage order boards');

it('opens a stage that collapse all folded on a phone and leaves the desktop board collapsed', function (string $model, string $fieldCode, string $path, CrmEntity $entity): void {
    $user = User::factory()->withWorkspace()->create();
    $ids = boardStageOptionIds($model, $fieldCode);
    $record = boardRecord($user, $model, $fieldCode, $ids[0]);
    $title = $record instanceof Task ? $record->title : $record->name;
    $toggle = '[aria-label='.json_encode(boardStage($ids[0])->name).'] h2 button';

    $page = openBoard($user, $path);
    pressLayout($page, 'Collapsed columns')->assertScript(COLLAPSED_COLUMN_IDS, $ids);

    $page->resize(390, 844)->navigate("/app/{$user->currentWorkspace->slug}/{$path}")
        ->assertAttribute($toggle, 'aria-expanded', 'false')
        ->click($toggle)
        ->assertAttribute($toggle, 'aria-expanded', 'true')
        ->assertVisible(byRole('button', "Actions for {$title}"))
        ->assertNoJavaScriptErrors();

    expect(storedBoardState($user, $entity)?->columnsCollapsed)->toBeTrue();
})->with('stage order boards');

it('collapses one stage after collapse all and expand all on one page load, and its rail expands only itself', function (string $model, string $fieldCode, string $path, CrmEntity $entity): void {
    $user = User::factory()->withWorkspace()->create();
    $ids = boardStageOptionIds($model, $fieldCode);

    $page = openBoard($user, $path);

    pressLayout($page, 'Collapsed columns')->assertScript(COLLAPSED_COLUMN_IDS, $ids);
    pressLayout($page, 'Expanded columns')->assertScript(COLLAPSED_COLUMN_IDS, []);

    collapseStageFromMenu($page, $ids[0]);
    waitForCollapsed($page, $user, $entity, [$ids[0]]);

    $page->click(boardHeading($ids[0]));
    waitForCollapsed($page, $user, $entity, []);

    expect(storedBoardState($user, $entity)->columnsCollapsed)->toBeFalse();
    $page->assertNoJavaScriptErrors();
})->with('stage order boards');

it('drags an open column by its empty tray and keeps the order after a reload', function (string $model, string $fieldCode, string $path, CrmEntity $entity): void {
    $user = User::factory()->withWorkspace()->create();
    $ids = boardStageOptionIds($model, $fieldCode);
    $expected = [$ids[1], $ids[0], ...array_slice($ids, 2)];

    $page = openBoard($user, $path);

    dragOnBoard($page, boardCell($ids[0]), boardHeading($ids[1]));
    waitForStoredStageOrder($page, $user, $entity, $expected);

    $page->navigate("/app/{$user->currentWorkspace->slug}/{$path}")
        ->assertScript(BOARD_COLUMN_IDS, $expected)
        ->assertNoJavaScriptErrors();
})->with('stage order boards');

it('drags a collapsed rail, keeps the order and leaves it collapsed, while a plain click still expands it', function (string $model, string $fieldCode, string $path, CrmEntity $entity): void {
    $user = User::factory()->withWorkspace()->create();
    $ids = boardStageOptionIds($model, $fieldCode);
    $expected = [$ids[1], $ids[0], ...array_slice($ids, 2)];

    $page = openBoard($user, $path);

    collapseStageFromMenu($page, $ids[0])->assertScript(COLLAPSED_COLUMN_IDS, [$ids[0]]);
    collapseStageFromMenu($page, $ids[1]);
    waitForCollapsed($page, $user, $entity, [$ids[0], $ids[1]]);

    dragOnBoard($page, boardHeading($ids[0]), boardHeading($ids[1]));
    waitForStoredStageOrder($page, $user, $entity, $expected);
    $page->wait(0.5);
    waitForCollapsed($page, $user, $entity, [$ids[1], $ids[0]]);

    $page->navigate("/app/{$user->currentWorkspace->slug}/{$path}")
        ->assertScript(BOARD_COLUMN_IDS, $expected)
        ->assertScript(COLLAPSED_COLUMN_IDS, [$ids[1], $ids[0]])
        ->click(boardHeading($ids[0]));
    waitForCollapsed($page, $user, $entity, [$ids[1]]);

    $page->assertNoJavaScriptErrors();
})->with('stage order boards');

it('still moves a card between two columns now that a column drags by its tray', function (string $model, string $fieldCode, string $path, CrmEntity $entity): void {
    $user = User::factory()->withWorkspace()->create();
    $ids = boardStageOptionIds($model, $fieldCode);
    $record = boardRecord($user, $model, $fieldCode, $ids[0]);

    $page = openBoard($user, $path)->assertVisible(boardCard($record));

    dragOnBoard($page, boardCard($record), boardCell($ids[1]));
    waitForColumnValue($page, $record, $fieldCode, $ids[1]);

    $page->assertVisible(boardCell($ids[1])." [data-card=\"{$record->getKey()}\"]")
        ->assertScript(BOARD_COLUMN_IDS, $ids)
        ->assertNoJavaScriptErrors();

    expect(storedStageOrder($user, $entity))->toBeNull();
})->with('stage order boards');

<?php

declare(strict_types=1);

use App\Enums\CrmEntity;
use App\Enums\CustomAttributes\OpportunityField;
use App\Enums\CustomAttributes\TaskField;
use App\Models\Opportunity;
use App\Models\Task;
use App\Models\User;
use App\Web\Boards\Controllers\BoardColumnOrderController;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Route;

mutates(BoardColumnOrderController::class);
pest()->group('webkit');

it('keeps header dragging alive after leaving the board and coming back', function (string $model, string $fieldCode, string $path, CrmEntity $entity): void {
    $user = User::factory()->withWorkspace()->create();
    $ids = boardStageOptionIds($model, $fieldCode);

    $page = openBoard($user, $path)
        ->click('internal:role=button[name=/, switch view$/]')
        ->click('[data-drag-key="list"] >> [role=menuitem] >> nth=0')
        ->assertVisible(byRole('button', 'Add filter'))
        ->assertMissing('[data-board]')
        ->back()
        ->assertVisible(boardHeading($ids[0]));

    dragOnBoard($page, boardHeading($ids[0]), boardHeading($ids[1]));
    waitForStoredStageOrder($page, $user, $entity, [$ids[1], $ids[0], ...array_slice($ids, 2)]);

    $page->assertNoJavaScriptErrors();
})->with('stage order boards');

it('puts the columns back and says so when the order cannot be saved', function (string $model, string $fieldCode, string $path, CrmEntity $entity): void {
    config(['app.debug' => false]);
    Route::put('order-fails', fn (): Response => response('', 500));

    $user = User::factory()->withWorkspace()->create();
    $ids = boardStageOptionIds($model, $fieldCode);

    $page = openBoard($user, $path);
    $page->script('(() => { const { open } = XMLHttpRequest.prototype; XMLHttpRequest.prototype.open = function (method, url, ...rest) { return open.call(this, method, String(url).endsWith("/columns/order") ? "/order-fails" : url, ...rest); }; })()');

    dragOnBoard($page, boardHeading($ids[0]), boardHeading($ids[1]));

    $page->assertVisible('[data-slot="toast"][data-type="error"]')
        ->assertScript(BOARD_COLUMN_IDS, $ids);

    expect(storedStageOrder($user, $entity))->toBeNull();
})->with('stage order boards');

it('starts no drag and saves nothing from the add button of a column', function (string $model, string $fieldCode, string $path, CrmEntity $entity): void {
    $user = User::factory()->withWorkspace()->create();
    $ids = boardStageOptionIds($model, $fieldCode);
    $column = "[data-board] [data-column=\"{$ids[0]}\"]";

    $page = openBoard($user, $path);

    dragOnBoard($page, "{$column} header > button", boardHeading($ids[1]));
    $page->wait(1)->assertScript(BOARD_COLUMN_IDS, $ids);

    expect(storedStageOrder($user, $entity))->toBeNull();
})->with('stage order boards');

it('reorders the columns of a grouped board by their header', function (string $model, string $fieldCode, string $path, CrmEntity $entity, string $groupBy): void {
    $user = User::factory()->withWorkspace()->create();
    $ids = boardStageOptionIds($model, $fieldCode);
    $expected = [$ids[1], $ids[0], ...array_slice($ids, 2)];
    $record = boardRecord($user, $model, $fieldCode, $ids[0]);

    $page = openBoard($user, $path, query: "?groupBy={$groupBy}")
        ->assertVisible(boardCard($record));

    dragOnBoard($page, boardHeading($ids[0]), boardHeading($ids[1]));
    waitForStoredStageOrder($page, $user, $entity, $expected);

    $page->assertScript(BOARD_COLUMN_IDS, $expected)
        ->assertScript('[...document.querySelector("[data-board] [data-cell]").parentElement.querySelectorAll("[data-cell]")].map((cell) => cell.dataset.cell)', $expected)
        ->assertNoJavaScriptErrors();
})->with([
    'tasks' => [Task::class, TaskField::STATUS->value, 'tasks/board', CrmEntity::Task, 'assignee'],
    'opportunities' => [Opportunity::class, OpportunityField::STAGE->value, 'opportunities/board', CrmEntity::Opportunity, 'company'],
]);

it('returns focus to the stage menu button when Escape closes its row menu', function (string $model, string $fieldCode, string $path): void {
    $user = User::factory()->withWorkspace()->create();
    $ids = boardStageOptionIds($model, $fieldCode);
    $name = boardStage($ids[1])->name;
    $trigger = boardSettings(byRole('button', "Actions for {$name}"));

    $page = openBoardSettings(openBoard($user, $path), 'columns')
        ->click($trigger)
        ->assertVisible(byRole('menuitem', 'Move up'))
        ->keys(':focus', 'Escape')
        ->assertMissing(byRole('menuitem', 'Move up'))
        ->assertScript(focusedName(), "Actions for {$name}");

    $page->keys($trigger, 'Enter')
        ->assertVisible(byRole('menuitem', 'Move up'))
        ->keys(':focus', 'Escape')
        ->assertMissing(byRole('menuitem', 'Move up'))
        ->assertScript(focusedName(), "Actions for {$name}")
        ->assertVisible(byRole('group', 'Board view settings'))
        ->assertNoJavaScriptErrors();
})->with('stage order boards');

<?php

declare(strict_types=1);

use App\Data\BoardStateData;
use App\Domain\Boards\Actions\CreateCard;
use App\Domain\Boards\Actions\MoveCard;
use App\Enums\CrmEntity;
use App\Enums\CustomAttributes\OpportunityField;
use App\Enums\CustomAttributes\TaskField;
use App\Models\Company;
use App\Models\Opportunity;
use App\Models\Task;
use App\Models\User;
use App\Web\Boards\Controllers\BoardCardAttributeController;
use App\Web\Boards\Controllers\BoardColumnVisibilityController;

mutates(BoardCardAttributeController::class, BoardColumnVisibilityController::class, CreateCard::class, MoveCard::class);
pest()->group('webkit');

it('shows the no value column from the first row, ringed in grey, takes cards in and out and cannot be dragged', function (string $model, string $fieldCode, string $path, CrmEntity $entity, string $lanes, string $noValue): void {
    $user = User::factory()->withWorkspace()->create();
    $ids = boardStageOptionIds($model, $fieldCode);
    $none = BoardStateData::NO_VALUE_COLUMN;
    $record = boardRecord($user, $model, $fieldCode, $ids[0]);
    $card = boardCard($record);

    $page = openBoard($user, $path)
        ->assertVisible($card)
        ->assertScript(BOARD_COLUMN_IDS, $ids);

    openBoardSettings($page, 'columns')
        ->assertScript('document.querySelector("[role=group][aria-label=\"Board view settings\"] [role=switch]").getAttribute("aria-label")', "Show {$noValue}")
        ->click(boardSettings(byRole('switch', "Show {$noValue}")))
        ->assertScript(BOARD_COLUMN_IDS, [$none, ...$ids]);
    closeBoardSettings($page);

    $ring = $page->script("(() => { const heading = document.querySelector('[data-board] [data-column=\"{$none}\"] [data-column-handle]'); const ring = getComputedStyle(heading.firstElementChild); return { width: Math.round(parseFloat(ring.width)), ringed: parseFloat(ring.borderTopWidth) >= 1 && parseFloat(ring.borderTopWidth) <= 1.5, style: ring.borderTopStyle, fill: ring.backgroundColor, grey: ring.borderTopColor !== getComputedStyle(heading).color }; })()");

    dragOnBoard($page, boardHeading($none), boardHeading($ids[1]));
    $page->wait(1)->assertScript(BOARD_COLUMN_IDS, [$none, ...$ids]);

    expect($ring)->toBe(['width' => 8, 'ringed' => true, 'style' => 'solid', 'fill' => 'rgba(0, 0, 0, 0)', 'grey' => true])
        ->and(storedStageOrder($user, $entity) ?? [])->toBe([]);

    dragOnBoard($page, $card, boardCell($none));
    waitForColumnValue($page, $record, $fieldCode, null);
    $page->assertVisible(boardCell($none)." [data-card=\"{$record->getKey()}\"]");

    dragOnBoard($page, $card, boardCell($ids[1]));
    waitForColumnValue($page, $record, $fieldCode, $ids[1]);

    groupBoardIntoLanes($page, $lanes);
    $lane = $page->script("document.querySelector('{$card}').closest('[data-lane]').dataset.lane");

    dragOnBoard($page, $card, boardCell($none, $lane));
    waitForColumnValue($page, $record, $fieldCode, null);
    $page->assertVisible(boardCell($none, $lane)." [data-card=\"{$record->getKey()}\"]");

    dragOnBoard($page, $card, boardCell($ids[0], $lane));
    waitForColumnValue($page, $record, $fieldCode, $ids[0]);

    dragOnBoard($page, boardHeading($none), boardHeading($ids[1]));
    $page->wait(1)
        ->assertScript(BOARD_COLUMN_IDS, [$none, ...$ids])
        ->assertNoJavaScriptErrors();
})->with([
    'tasks' => [Task::class, TaskField::STATUS->value, 'tasks/board', CrmEntity::Task, 'Assignee', 'No Status'],
    'opportunities' => [Opportunity::class, OpportunityField::STAGE->value, 'opportunities/board', CrmEntity::Opportunity, 'Company', 'No Stage'],
]);

it('creates a card from the header at the bottom of the first visible column', function (string $model, string $fieldCode, string $path, string $title, string $new): void {
    $user = User::factory()->withWorkspace()->create();
    $ids = boardStageOptionIds($model, $fieldCode);

    foreach (['Existing one' => 1000, 'Existing two' => 2000] as $name => $position) {
        boardRecord($user, $model, $fieldCode, $ids[1], [$title => $name, 'order_column' => $position]);
    }

    $page = openBoard($user, $path)->assertVisible('[data-board] [data-card] >> nth=1');

    openBoardSettings($page, 'columns')
        ->click(boardSettings(byRole('switch', 'Show '.boardStage($ids[0])->name)))
        ->assertScript(BOARD_COLUMN_IDS, array_slice($ids, 1));

    closeBoardSettings($page)
        ->click(byRole('button', $new))
        ->type('[role=dialog] input[type="text"] >> nth=0', 'Brand new card')
        ->click('[role=dialog] button[type="submit"]')
        ->assertScript("[...document.querySelectorAll('[data-board] [data-column=\"{$ids[1]}\"] [data-card-title]')].map((title) => title.textContent)", ['Existing one', 'Existing two', 'Brand new card'])
        ->assertNoJavaScriptErrors();
})->with([
    'tasks' => [Task::class, TaskField::STATUS->value, 'tasks/board', 'title', 'New task'],
    'opportunities' => [Opportunity::class, OpportunityField::STAGE->value, 'opportunities/board', 'name', 'New opportunity'],
]);

function cardReads(string $card, string $first, string $second): string
{
    return "(() => { const text = document.querySelector('{$card}').textContent; const [a, b] = [text.indexOf('{$first}'), text.indexOf('{$second}')]; return a >= 0 && b > a; })()";
}

it('adds an attribute to the card, reorders two with a drag of the handle and removes one', function (string $model, string $fieldCode, string $path, CrmEntity $entity, string $markerKey, string $markerLabel, string $marker): void {
    $user = User::factory()->withWorkspace()->create(['name' => 'Olivia Hart']);
    $creator = 'Olivia Hart';
    $ids = boardStageOptionIds($model, $fieldCode);
    Company::factory()->recycle([$user, $user->currentWorkspace])->create(['name' => 'Northwind Traders']);
    $record = boardRecord($user, $model, $fieldCode, $ids[0], ['creator_id' => $user->getKey()], $model === Task::class ? [TaskField::PRIORITY->value => boardStageOptionIds(Task::class, TaskField::PRIORITY->value)[0]] : []);
    $card = boardCard($record);

    $page = openBoard($user, $path)
        ->assertSeeIn($card, $marker)
        ->assertDontSeeIn($card, $creator);

    openBoardSettings($page, 'add')
        ->click(boardSettings('internal:role=button[name=/^created by$/i]'))
        ->assertSeeIn($card, $creator)
        ->assertScript(cardReads($card, $marker, $creator), true)
        ->click(boardSettings(byRole('button', 'Back')))
        ->assertVisible(boardSettings('[data-drag-key="creator"]'));

    $order = $page->script(BOARD_SETTINGS_ROWS);
    expect(last($order))->toBe('creator');

    for ($at = count($order) - 1; $at > array_search($markerKey, $page->script(BOARD_SETTINGS_ROWS), true); $at--) {
        $page->page()->locator(boardSettings('[data-drag-key="creator"] > button >> nth=0'))
            ->dragTo($page->page()->locator(boardSettings("[data-drag-key=\"{$order[$at - 1]}\"]")), ['steps' => 10, 'targetPosition' => ['x' => 12, 'y' => 4]]);
        [$order[$at - 1], $order[$at]] = [$order[$at], $order[$at - 1]];
        waitForPage($page, fn (): bool => storedBoardState($user, $entity)?->cardAttributes === $order);
        expect(storedBoardState($user, $entity)->cardAttributes)->toBe($order);
    }

    $page->assertScript(cardReads($card, $creator, $marker), true)
        ->click(boardSettings(byRole('button', "Actions for {$markerLabel}")))
        ->click(byRole('menuitem', 'Remove from card'))
        ->assertDontSeeIn($card, $marker)
        ->assertMissing(boardSettings("[data-drag-key=\"{$markerKey}\"]"))
        ->assertSeeIn($card, $creator);

    $left = array_values(array_diff($order, [$markerKey]));
    waitForPage($page, fn (): bool => storedBoardState($user, $entity)?->cardAttributes === $left);
    expect(storedBoardState($user, $entity)->cardAttributes)->toBe($left);

    $page->click(boardSettings(byRole('button', 'Visible attribute options')))
        ->click(byRole('menuitem', 'Restore defaults'))
        ->assertMissing(boardSettings(byRole('button', 'Visible attribute options')))
        ->assertSeeIn($card, $marker)
        ->assertDontSeeIn($card, $creator)
        ->click(byRole('button', 'Undo'))
        ->assertSeeIn($card, $creator)
        ->assertDontSeeIn($card, $marker);

    waitForPage($page, fn (): bool => storedBoardState($user, $entity)?->cardAttributes === $left);
    expect(storedBoardState($user, $entity)->cardAttributes)->toBe($left);

    $page->assertMissing(byRole('group', 'Board view settings'));

    openBoardSettings($page, 'add')
        ->click(boardSettings(byRole('button', 'Create new attribute')))
        ->assertVisible('[data-slot="dialog-content"]')
        ->assertScript('document.activeElement?.closest("[data-slot=dialog-content]") !== null', true)
        ->keys(':focus', 'Escape')
        ->assertMissing('[data-slot="dialog-content"]')
        ->assertScript('document.activeElement?.hasAttribute("data-view-settings")', true)
        ->assertNoJavaScriptErrors();
})->with([
    'tasks' => [Task::class, TaskField::STATUS->value, 'tasks/board', CrmEntity::Task, 'custom_attributes.priority', 'Priority', 'Low'],
    'opportunities' => [Opportunity::class, OpportunityField::STAGE->value, 'opportunities/board', CrmEntity::Opportunity, 'company', 'Company', 'Northwind Traders'],
]);

it('moves focus to the next attribute once one is removed, and to the button that adds one once the defaults are back', function (): void {
    $user = User::factory()->withWorkspace()->create();

    $page = openBoardSettings(openBoard($user, 'opportunities/board'));
    $next = $page->script('[...document.querySelectorAll("[role=group][aria-label=\"Board view settings\"] [data-drag-key] [data-row-menu]")][1].getAttribute("aria-label")');

    $page->click(boardSettings('[data-drag-key] [data-row-menu] >> nth=0'))
        ->click(byRole('menuitem', 'Remove from card'))
        ->assertMissing(byRole('menuitem', 'Remove from card'))
        ->assertScript(focusedName(), $next)
        ->click(boardSettings(byRole('button', 'Visible attribute options')))
        ->click(byRole('menuitem', 'Restore defaults'))
        ->assertMissing(boardSettings(byRole('button', 'Visible attribute options')))
        ->assertScript(focusedName(), 'Add attribute to view');
});

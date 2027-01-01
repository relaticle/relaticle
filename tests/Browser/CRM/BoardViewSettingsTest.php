<?php

declare(strict_types=1);

use App\Actions\CustomAttributes\CreateCustomAttribute;
use App\Actions\Views\SaveBoardState;
use App\Enums\CrmEntity;
use App\Enums\CustomAttributes\OpportunityField;
use App\Enums\CustomAttributes\TaskField;
use App\Enums\SavedViewType;
use App\Models\Company;
use App\Models\Opportunity;
use App\Models\SavedView;
use App\Models\Task;
use App\Models\User;
use App\Web\Boards\Controllers\BoardPageController;
use Pest\Browser\Api\AwaitableWebpage;

mutates(BoardPageController::class, SaveBoardState::class);
pest()->group('webkit');

it('filters a board from the bar, saves it as a view and finds it again from the list', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $stage = boardStageOptionIds(Opportunity::class, OpportunityField::STAGE->value)[0];

    foreach (['Acme rollout' => 'Acme Robotics', 'Globex rollout' => 'Globex'] as $name => $company) {
        $company = Company::factory()->recycle([$user, $workspace])->create(['name' => $company]);
        boardRecord($user, Opportunity::class, OpportunityField::STAGE->value, $stage, ['name' => $name, 'company_id' => $company->getKey()]);
    }

    $page = openBoard($user, 'opportunities/board')->assertCount('[data-board] [data-card]', 2);

    addCompaniesChip($page, 'Company', 'is any of')
        ->click('internal:role=listbox[name=/^Value for Company is any of/] >> '.byRole('option', 'Acme Robotics'))
        ->assertCount('[data-board] [data-card]', 1)
        ->assertSeeIn('[data-board]', 'Acme rollout')
        ->assertDontSeeIn('[data-board]', 'Globex rollout')
        ->assertVisible(byRole('group', 'Company is any of Acme Robotics'))
        ->click('internal:role=button[name=/, switch view$/]')
        ->click(byRole('menuitem', 'Create new view'))
        ->type(inRole('dialog', 'Create view', 'internal:label="Name"i'), 'Acme pipeline')
        ->click(inRole('dialog', 'Create view', 'button[type="submit"]'))
        ->assertMissing(byRole('dialog', 'Create view'))
        ->assertVisible(byRole('button', 'Acme pipeline, switch view'))
        ->navigate("/app/{$workspace->slug}/opportunities?view=all")
        ->click('internal:role=button[name=/, switch view$/]')
        ->click(byRole('menuitem', 'Acme pipeline'))
        ->assertPathIs("/app/{$workspace->slug}/opportunities/board")
        ->assertVisible(byRole('button', 'Acme pipeline, switch view'))
        ->assertVisible(byRole('group', 'Company is any of Acme Robotics'))
        ->assertCount('[data-board] [data-card]', 1)
        ->assertSeeIn('[data-board]', 'Acme rollout')
        ->assertNoJavaScriptErrors();

    expect(SavedView::query()->withoutGlobalScopes()->where('name', 'Acme pipeline')->sole()->type)->toBe(SavedViewType::Board);
});

it('groups a board by another attribute, hides a column, drags a header and shows the column in its old slot', function (string $model, string $fieldCode, string $otherCode, string $otherName, string $path): void {
    $user = User::factory()->withWorkspace()->create();

    if ($otherCode === 'region') {
        resolve(CreateCustomAttribute::class)->execute($user, [
            'entity_type' => 'opportunity',
            'name' => 'Region',
            'code' => 'region',
            'type' => 'select',
            'options' => [['name' => 'Americas'], ['name' => 'Europe'], ['name' => 'Asia'], ['name' => 'Africa']],
        ]);
    }

    $ids = boardStageOptionIds($model, $otherCode);
    $hidden = $ids[1];
    $switch = boardSettings(byRole('switch', 'Show '.boardStage($hidden)->name));
    $afterHide = array_values(array_diff($ids, [$hidden]));
    $afterShow = [$afterHide[1], $hidden, $afterHide[0], ...array_slice($afterHide, 2)];

    $page = openBoard($user, $path)->assertScript(BOARD_COLUMN_IDS, boardStageOptionIds($model, $fieldCode));

    openBoardSettings($page, 'field')
        ->click(boardSettings(byRole('menuitemradio', $otherName)))
        ->assertScript(BOARD_COLUMN_IDS, $ids)
        ->assertSeeIn(boardSettings('[data-board-setting="field"]'), $otherName)
        ->click(boardSettings('[data-board-setting="field"]'))
        ->assertAttribute(boardSettings(byRole('menuitemradio', $otherName)), 'aria-checked', 'true')
        ->click(boardSettings(byRole('button', 'Back')))
        ->click(boardSettings('[data-board-setting="columns"]'))
        ->click($switch)
        ->assertScript(BOARD_COLUMN_IDS, $afterHide);

    closeBoardSettings($page);
    dragOnBoard($page, boardHeading($afterHide[1]), boardHeading($afterHide[0]));
    $page->assertScript(BOARD_COLUMN_IDS, [$afterHide[1], $afterHide[0], ...array_slice($afterHide, 2)]);

    openBoardSettings($page, 'columns')
        ->click($switch)
        ->assertScript(BOARD_COLUMN_IDS, $afterShow)
        ->assertAttribute($switch, 'aria-checked', 'true')
        ->wait(0.5)
        ->navigate("/app/{$user->ownedWorkspaces()->first()->slug}/{$path}")
        ->assertVisible(boardHeading($hidden))
        ->assertScript(BOARD_COLUMN_IDS, $afterShow)
        ->assertNoJavaScriptErrors();
})->with([
    'tasks' => [Task::class, TaskField::STATUS->value, TaskField::PRIORITY->value, 'Priority', 'tasks/board'],
    'opportunities' => [Opportunity::class, OpportunityField::STAGE->value, 'region', 'Region', 'opportunities/board'],
]);

it('keeps a view settings panel open on the same panel after a switch, a move up and a dragged row', function (string $model, string $fieldCode, string $path, CrmEntity $entity): void {
    $user = User::factory()->withWorkspace()->create();
    $ids = boardStageOptionIds($model, $fieldCode);
    $drag = function (AwaitableWebpage $page, string $from, string $to): void {
        $page->page()->locator(boardSettings("[data-drag-key=\"{$from}\"] > button >> nth=0"))
            ->dragTo($page->page()->locator(boardSettings("[data-drag-key=\"{$to}\"]")), ['steps' => 10, 'targetPosition' => ['x' => 12, 'y' => 28]]);
    };

    $page = openBoardSettings(openBoard($user, $path), 'columns')
        ->click(boardSettings(byRole('switch', 'Show '.boardStage(last($ids))->name)))
        ->assertScript(BOARD_COLUMN_IDS, array_slice($ids, 0, -1))
        ->assertScript(BOARD_SETTINGS_ROWS, $ids);

    $drag($page, $ids[0], $ids[1]);
    $moved = [$ids[1], $ids[0], ...array_slice($ids, 2)];
    waitForStoredStageOrder($page, $user, $entity, $moved);

    $page->wait(0.5)
        ->assertScript(BOARD_SETTINGS_ROWS, $moved)
        ->assertScript(BOARD_COLUMN_IDS, array_values(array_diff($moved, [last($ids)])))
        ->click(boardSettings(byRole('button', 'Back')))
        ->assertVisible(boardSettings('[data-board-setting="columns"]'));

    $before = $page->script(BOARD_SETTINGS_ROWS);
    expect(count($before))->toBeGreaterThan(2);
    $swapped = [$before[1], $before[0], ...array_slice($before, 2)];

    $page->click(boardSettings(byRole('switch', 'Hide empty attributes')))
        ->assertAttribute(boardSettings(byRole('switch', 'Hide empty attributes')), 'aria-checked', 'false')
        ->click(boardSettings("[data-drag-key=\"{$before[1]}\"] [data-row-menu]"))
        ->click(byRole('menuitem', 'Move up'));

    waitForPage($page, fn (): bool => storedBoardState($user, $entity)?->cardAttributes === $swapped);
    expect(storedBoardState($user, $entity)->cardAttributes)->toBe($swapped);

    $page->wait(0.5)->assertScript(BOARD_SETTINGS_ROWS, $swapped);

    $drag($page, $swapped[0], $swapped[1]);
    waitForPage($page, fn (): bool => storedBoardState($user, $entity)?->cardAttributes === $before);
    expect(storedBoardState($user, $entity)->cardAttributes)->toBe($before);

    $page->wait(0.5)
        ->assertScript(BOARD_SETTINGS_ROWS, $before)
        ->assertVisible(boardSettings('[data-board-setting="columns"]'))
        ->assertNoJavaScriptErrors();
})->with('stage order boards');

function boardSizes(AwaitableWebpage $page, string $card): array
{
    $page->wait(0.3);
    $column = '[data-board] [data-column] >> nth=0';

    return ['column' => round(boxOf($page, $column)['width']), 'card' => round(boxOf($page, $card)['height'])];
}

it('compacts cards flat and with lanes, every time it is pressed', function (string $model, string $fieldCode, string $path, string $lanes): void {
    $user = User::factory()->withWorkspace()->create();
    $record = boardRecord($user, $model, $fieldCode, boardStageOptionIds($model, $fieldCode)[0], [], $model === Task::class ? [TaskField::DESCRIPTION->value => '<p>Short</p>'] : []);
    $card = boardCard($record);

    $page = openBoard($user, $path)->assertVisible($card);
    $full = boardSizes($page, $card);

    $compact = boardSizes(pressLayout($page, 'Compact cards'), $card);
    expect($compact['card'])->toBeLessThan($full['card'])
        ->and($compact['column'])->toBe($full['column'])
        ->and(boardSizes(pressLayout($page, 'Full cards'), $card))->toBe($full)
        ->and(boardSizes(pressLayout($page, 'Compact cards'), $card))->toBe($compact);

    groupBoardIntoLanes($page, $lanes);

    expect(boardSizes($page, $card))->toBe($compact)
        ->and(boardSizes(pressLayout($page, 'Full cards'), $card)['card'])->toBeGreaterThan($compact['card']);

    $page->assertNoJavaScriptErrors();
})->with([
    'tasks' => [Task::class, TaskField::STATUS->value, 'tasks/board', 'Assignee'],
    'opportunities' => [Opportunity::class, OpportunityField::STAGE->value, 'opportunities/board', 'Company'],
]);

it('keeps the add row in place when the cards switch between compact and full', function (string $model, string $fieldCode, string $path): void {
    $user = User::factory()->withWorkspace()->create();
    $addRow = boardCell(boardStageOptionIds($model, $fieldCode)[0]).' >> internal:role=button[name=/^(Add Task|Add Opportunity)$/]';

    $page = openBoard($user, $path)->assertVisible($addRow);
    $full = [boxOf($page, $addRow), boxOf($page, "{$addRow} >> svg")];

    pressLayout($page, 'Compact cards')->wait(0.3);

    expect([boxOf($page, $addRow), boxOf($page, "{$addRow} >> svg")])->toBe($full);

    $page->assertNoJavaScriptErrors();
})->with('stage order boards');

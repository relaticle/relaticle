<?php

declare(strict_types=1);

use App\Enums\CrmEntity;
use App\Models\User;
use App\Web\Boards\Controllers\BoardColumnOrderController;

mutates(BoardColumnOrderController::class);
pest()->group('webkit');

it('keeps header dragging alive after a card moved and after a card was opened', function (string $model, string $fieldCode, string $path, CrmEntity $entity): void {
    $user = User::factory()->withWorkspace()->create();
    $ids = boardStageOptionIds($model, $fieldCode);
    $record = boardRecord($user, $model, $fieldCode, $ids[0]);

    $page = openBoard($user, $path)->assertVisible(boardCard($record));

    dragOnBoard($page, boardHeading($ids[0]), boardHeading($ids[1]));
    waitForStoredStageOrder($page, $user, $entity, [$ids[1], $ids[0], ...array_slice($ids, 2)]);

    dragOnBoard($page, boardCard($record), boardCell($ids[1]));
    waitForColumnValue($page, $record, $fieldCode, $ids[1]);

    dragOnBoard($page, boardHeading($ids[2]), boardHeading($ids[1]));
    waitForStoredStageOrder($page, $user, $entity, [$ids[2], $ids[1], $ids[0], ...array_slice($ids, 3)]);

    if ($entity === CrmEntity::Task) {
        $page->click(boardCard($record).' >> [data-card-title]')
            ->assertVisible(byRole('dialog', "Edit {$record->title}"))
            ->keys(':focus', 'Escape')
            ->assertMissing(byRole('dialog', "Edit {$record->title}"));
    } else {
        $page->hover(boardCard($record))
            ->click(boardCard($record).' >> [data-preview-trigger]')
            ->assertVisible('[data-slot="record-preview"]')
            ->keys('[data-slot="record-preview"]', 'Escape')
            ->assertMissing('[data-slot="record-preview"]');
    }

    dragOnBoard($page, boardHeading($ids[0]), boardHeading($ids[2]));
    waitForStoredStageOrder($page, $user, $entity, [$ids[0], $ids[2], $ids[1], ...array_slice($ids, 3)]);

    $page->assertScript(BOARD_COLUMN_IDS, [$ids[0], $ids[2], $ids[1], ...array_slice($ids, 3)])
        ->assertNoJavaScriptErrors();
})->with('stage order boards');

it('keeps a dragged column among the columns and never stores a partial order', function (string $model, string $fieldCode, string $path, CrmEntity $entity): void {
    $user = User::factory()->withWorkspace()->create();
    $ids = boardStageOptionIds($model, $fieldCode);
    $expected = [$ids[1], $ids[0], ...array_slice($ids, 2)];

    $page = openBoard($user, $path);

    dragOnBoard($page, boardHeading($ids[0]), boardCell($ids[1]));
    waitForStoredStageOrder($page, $user, $entity, $expected);

    $page->assertScript(BOARD_COLUMN_IDS, $expected)
        ->assertScript('document.querySelectorAll("[data-column]").length', count($ids))
        ->assertNoJavaScriptErrors();
})->with('stage order boards');

it('drops a column on the first place when the pointer lets go before the board has drawn the move', function (string $model, string $fieldCode, string $path, CrmEntity $entity): void {
    $user = User::factory()->withWorkspace()->create();
    $ids = boardStageOptionIds($model, $fieldCode);
    $expected = [$ids[2], $ids[0], $ids[1], ...array_slice($ids, 3)];
    [$from, $to] = [json_encode(boardHeading($ids[2])), json_encode(boardHeading($ids[0]))];

    $page = openBoard($user, $path);
    $page->script(<<<JS
        (() => {
            const heading = document.querySelector({$from});
            const middle = (element) => { const { left, top, width, height } = element.getBoundingClientRect(); return { clientX: left + width / 2, clientY: top + height / 2 }; };
            const fire = (type, point) => heading.dispatchEvent(new PointerEvent(type, { bubbles: true, cancelable: true, pointerId: 1, pointerType: 'mouse', isPrimary: true, button: 0, ...point }));
            const target = middle(document.querySelector({$to}));

            fire('pointerdown', middle(heading));
            fire('pointermove', target);
            fire('pointerup', target);
        })()
        JS);
    waitForStoredStageOrder($page, $user, $entity, $expected);

    $page->assertScript(BOARD_COLUMN_IDS, $expected)
        ->assertNoJavaScriptErrors();
})->with('stage order boards');

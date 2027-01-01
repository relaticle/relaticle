<?php

declare(strict_types=1);

use App\Domain\Boards\Actions\MoveCard;
use App\Enums\CrmEntity;
use App\Enums\CustomAttributes\OpportunityField;
use App\Enums\CustomAttributes\TaskField;
use App\Models\Opportunity;
use App\Models\Task;
use App\Models\User;
use App\Web\Boards\Controllers\BoardPageController;
use App\Web\Boards\Controllers\BoardSettingController;

mutates(BoardPageController::class, BoardSettingController::class, MoveCard::class);
pest()->group('webkit');

const PAGE_SCROLLS = '(() => { const scrolls = []; for (let box = document.querySelector("[data-board]").parentElement; box; box = box.parentElement) { if (box.scrollHeight > box.clientHeight && ["auto", "scroll"].includes(getComputedStyle(box).overflowY)) { scrolls.push(box.tagName); } } return scrolls.length > 0 || document.documentElement.scrollHeight > innerHeight; })()';

const PHONE_STAGES = '[...document.querySelectorAll("main section:not([data-column]):has(h2 button[aria-expanded])")].map((stage) => stage.getAttribute("aria-label"))';

it('scrolls a long column inside the board without scrolling the page', function (string $model, string $fieldCode, string $dateFieldCode, string $path): void {
    $user = User::factory()->withWorkspace()->create();
    $stage = boardStageOptionIds($model, $fieldCode)[0];

    foreach (range(1, 20) as $ignored) {
        $record = boardRecord($user, $model, $fieldCode, $stage, [], [$dateFieldCode => now()->addWeek()]);
    }

    $page = openBoard($user, $path)
        ->assertCount(boardCell($stage).' >> [data-card]', 20)
        ->assertScript(PAGE_SCROLLS, false);

    $tray = boardCell($stage).' [data-drag-scroll]';

    expect($page->script(<<<JS
        (() => {
            const tray = document.querySelector('{$tray}');
            const board = document.querySelector('[data-board]').getBoundingClientRect();
            const box = tray.getBoundingClientRect();
            const card = tray.querySelector('[data-card]').getBoundingClientRect();

            return {
                columnScrolls: tray.scrollHeight > tray.clientHeight,
                insideBoard: box.bottom <= board.bottom && board.bottom <= innerHeight,
                thumbRoom: Math.round(box.right - card.right),
            };
        })()
        JS))->toBe(['columnScrolls' => true, 'insideBoard' => true, 'thumbRoom' => 12]);

    $page->script("(() => { const tray = document.querySelector('{$tray}'); tray.scrollTop = tray.scrollHeight; })()");

    $page->assertScript("(() => { const tray = document.querySelector('{$tray}').getBoundingClientRect(); const last = [...document.querySelectorAll('{$tray} [data-card]')].at(-1).getBoundingClientRect(); return last.top >= tray.top && last.bottom <= tray.bottom; })()", true)
        ->assertScript(PAGE_SCROLLS, false)
        ->assertNoJavaScriptErrors();
})->with([
    'tasks' => [Task::class, TaskField::STATUS->value, TaskField::DUE_DATE->value, 'tasks/board'],
    'opportunities' => [Opportunity::class, OpportunityField::STAGE->value, OpportunityField::CLOSE_DATE->value, 'opportunities/board'],
]);

it('puts the badges of a task card below a short description', function (): void {
    $user = User::factory()->withWorkspace()->create(['name' => 'Olivia Hart']);
    $record = boardRecord($user, Task::class, TaskField::STATUS->value, boardStageOptionIds(Task::class, TaskField::STATUS->value)[0], ['title' => 'Short card'], [TaskField::DESCRIPTION->value => '<p>Short</p>']);

    $page = openBoard($user, 'tasks/board')->assertVisible(boardCard($record).' >> '.byRole('img', 'Olivia Hart'));
    $description = boxOf($page, boardCard($record).' >> internal:text="Short"s');
    $assignee = boxOf($page, boardCard($record).' >> '.byRole('img', 'Olivia Hart'));

    expect($assignee['y'])->toBeGreaterThanOrEqual($description['y'] + $description['height'])
        ->and(round($assignee['x']))->toBe(round($description['x']));

    $page->assertNoJavaScriptErrors();
});

it('shows checklist progress as a sized badge on a task card', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $record = boardRecord($user, Task::class, TaskField::STATUS->value, boardStageOptionIds(Task::class, TaskField::STATUS->value)[0], ['title' => 'Checklist card'], [
        TaskField::DESCRIPTION->value => '<ul data-type="taskList">'
            .'<li data-checked="true" data-type="taskItem"><label><input type="checkbox" checked="checked"><span></span></label><div><p>Call Bob</p></div></li>'
            .'<li data-checked="false" data-type="taskItem"><label><input type="checkbox"><span></span></label><div><p>Send quote</p></div></li>'
            .'</ul>',
    ]);

    $badge = boardCard($record).' >> internal:text="1/2"s';
    $page = openBoard($user, 'tasks/board')->assertVisible($badge);
    $icon = boxOf($page, "{$badge} >> svg");

    expect($icon['width'])->toBeGreaterThan(0)->and($icon['height'])->toBe($icon['width']);

    $page->assertNoJavaScriptErrors();
});

it('fills the viewport with a grouped board and lines its headers up with the flat board', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $stage = boardStageOptionIds(Opportunity::class, OpportunityField::STAGE->value)[0];

    foreach (range(1, 12) as $ignored) {
        boardRecord($user, Opportunity::class, OpportunityField::STAGE->value, $stage);
    }

    $page = openBoard($user, 'opportunities/board');
    $flat = boxOf($page, boardHeading($stage));

    groupBoardIntoLanes($page, 'Company')->assertCount('[data-board] [data-card]', 12);

    expect(boxOf($page, boardHeading($stage)))->toBe($flat)
        ->and($page->script('(() => { const board = document.querySelector("[data-board]"); return { scrolls: board.scrollHeight > board.clientHeight, gapBelow: Math.round(innerHeight - board.getBoundingClientRect().bottom) }; })()'))
        ->toBe(['scrolls' => true, 'gapBelow' => 0]);

    $page->assertScript(PAGE_SCROLLS, false)->assertNoJavaScriptErrors();
});

it('gives cards the same inset and gap in a flat column and in a lane cell', function (string $model, string $fieldCode, string $path, string $lanes, string $add): void {
    $user = User::factory()->withWorkspace()->create();
    $stage = boardStageOptionIds($model, $fieldCode)[0];

    foreach (range(1, 2) as $ignored) {
        boardRecord($user, $model, $fieldCode, $stage);
    }

    $measure = fn (string $tray): string => <<<JS
        (() => {
            const round = (value) => Math.round(value * 10) / 10;
            const box = document.querySelector('{$tray}').getBoundingClientRect();
            const [first, second] = [...document.querySelectorAll('{$tray} [data-card]')].map((card) => card.getBoundingClientRect());

            return { left: round(first.left - box.left), right: round(box.right - first.right), top: round(first.top - box.top), gap: round(second.top - first.bottom), bottom: round(box.bottom - second.bottom) };
        })()
        JS;
    $inset = ['left' => 12, 'right' => 12, 'top' => 12, 'gap' => 10];

    $page = openBoard($user, $path)->assertCount(boardCell($stage).' >> [data-card]', 2);

    expect($page->script($measure(boardCell($stage).' [data-drag-scroll]')))->toMatchArray($inset);

    $card = boxOf($page, boardCell($stage).' >> [data-card] >> nth=0');
    $name = boxOf($page, boardHeading($stage).' >> span >> nth=0');
    $header = boxOf($page, "[data-board] [data-column=\"{$stage}\"] header");
    $addRow = boxOf($page, boardCell($stage).' >> '.byRole('button', $add));

    expect($name['x'])->toBe($card['x'])
        ->and([$header['x'], $header['width']])->toBe([$card['x'] - 12, $card['width'] + 24])
        ->and([$addRow['x'], $addRow['width']])->toBe([$card['x'], $card['width']]);

    groupBoardIntoLanes($page, $lanes)->assertCount(boardCell($stage).'[data-lane] >> [data-card]', 2);

    expect($page->script($measure(boardCell($stage).'[data-lane]')))->toEqual([...$inset, 'bottom' => 12]);

    $page->assertNoJavaScriptErrors();
})->with([
    'tasks' => [Task::class, TaskField::STATUS->value, 'tasks/board', 'Assignee', 'Add Task'],
    'opportunities' => [Opportunity::class, OpportunityField::STAGE->value, 'opportunities/board', 'Company', 'Add Opportunity'],
]);

function cardRows(string $card): string
{
    return <<<JS
        (() => {
            const round = (value) => Math.round(value * 10) / 10;
            const card = document.querySelector('{$card}');
            const style = getComputedStyle(card);
            const inner = card.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);
            const rows = [...card.children].filter((row) => getComputedStyle(row).position !== 'absolute' && row.getBoundingClientRect().height > 0);
            const boxes = rows.map((row) => row.getBoundingClientRect());

            return {
                gaps: boxes.slice(1).map((box, index) => round(box.top - boxes[index].bottom)),
                spare: boxes.slice(1).map((box) => Math.round(inner - box.width)),
                rows: rows.slice(1).map((row) => {
                    const box = row.getBoundingClientRect();
                    const [label, value] = [...row.children].map((part) => part.getBoundingClientRect());

                    return {
                        label: row.children[0].textContent.trim(),
                        beside: value !== undefined && value.left >= label.right && Math.abs(label.top + label.bottom - value.top - value.bottom) / 2 <= 2,
                        cut: [...row.querySelectorAll('*')].some((part) => part.getBoundingClientRect().right > box.right + 0.5),
                    };
                }),
            };
        })()
        JS;
}

it('keeps the preview close to the title and separates the metadata', function (string $model, string $fieldCode, string $path, array $values, array $gaps): void {
    $user = User::factory()->withWorkspace()->create();
    $record = boardRecord($user, $model, $fieldCode, boardStageOptionIds($model, $fieldCode)[0], [], $values);

    $page = openBoard($user, $path)->assertVisible(boardCard($record));

    expect($page->script(cardRows(boardCard($record)))['gaps'])->toEqual($gaps);

    $page->assertNoJavaScriptErrors();
})->with([
    'tasks' => [Task::class, TaskField::STATUS->value, 'tasks/board', [TaskField::DESCRIPTION->value => '<p>Short</p>'], [4, 8]],
    'opportunities' => [Opportunity::class, OpportunityField::STAGE->value, 'opportunities/board', [OpportunityField::AMOUNT->value => 5000, OpportunityField::CLOSE_DATE->value => '2030-01-15'], [8, 8]],
]);

it('gives an empty attribute its own line and labelled rows one gap, one line and room for their values', function (string $model, string $fieldCode, string $path, array $beside): void {
    $user = User::factory()->withWorkspace()->create();
    $values = $model === Task::class
        ? [TaskField::PRIORITY->value => boardStageOptionIds(Task::class, TaskField::PRIORITY->value)[0], TaskField::DESCRIPTION->value => '<p>Short</p>']
        : [OpportunityField::AMOUNT->value => 20000];
    $record = boardRecord($user, $model, $fieldCode, boardStageOptionIds($model, $fieldCode)[0], [], $values);

    $page = openBoard($user, $path)->assertVisible(boardCard($record));

    openBoardSettings($page)
        ->click(boardSettings(byRole('switch', 'Hide empty attributes')))
        ->assertSeeIn(boardCard($record), 'Empty');

    $empty = $page->script(cardRows(boardCard($record)));

    expect(array_unique($empty['spare']))->toBe([0]);

    $page->click(boardSettings(byRole('switch', 'Show attribute labels')))
        ->assertSeeIn(boardCard($record), $beside[0]);

    $labelled = $page->script(cardRows(boardCard($record)));
    $rows = collect($labelled['rows'])->keyBy('label');

    expect(array_unique($labelled['gaps']))->toEqual([8])
        ->and($rows->where('cut', true)->keys()->all())->toBe([])
        ->and($rows->where('beside', false)->keys()->all())->toBe($model === Task::class ? ['Description'] : [])
        ->and($rows->keys()->all())->toContain(...$beside);

    $page->assertNoJavaScriptErrors();
})->with([
    'tasks' => [Task::class, TaskField::STATUS->value, 'tasks/board', ['Priority', 'Assignees']],
    'opportunities' => [Opportunity::class, OpportunityField::STAGE->value, 'opportunities/board', ['Company', 'Amount']],
]);

it('shows every stage as one list on a 320px phone and keeps the columns from 640px', function (string $model, string $fieldCode, string $path): void {
    $user = User::factory()->withWorkspace()->create();
    $stages = array_map(fn (string $id): string => boardStage($id)->name, boardStageOptionIds($model, $fieldCode));

    $page = visitAs($user, "/app/{$user->ownedWorkspaces()->first()->slug}/{$path}", 320, 568)
        ->assertVisible(byRole('button', "Actions for {$stages[1]}"))
        ->assertScript(PHONE_STAGES, $stages)
        ->assertMissing('[data-board]')
        ->assertScript('document.documentElement.scrollWidth <= innerWidth', true);

    $page->resize(640, 900)
        ->assertVisible('[data-board] [data-column] >> nth=0')
        ->assertScript(PHONE_STAGES, [])
        ->assertNoJavaScriptErrors();
})->with('stage order boards');

it('moves a card on a phone by tapping a stage in its row sheet', function (string $model, string $fieldCode, string $path): void {
    $user = User::factory()->withWorkspace()->create();
    $ids = boardStageOptionIds($model, $fieldCode);
    [$from, $to] = [boardStage($ids[0])->name, boardStage($ids[1])->name];
    $record = boardRecord($user, $model, $fieldCode, $ids[0]);
    $title = $record->title ?? $record->name;
    $sheet = byRole('menu', "Actions for {$title}");

    $page = visitAs($user, "/app/{$user->ownedWorkspaces()->first()->slug}/{$path}", 430, 932)
        ->click(byRole('button', "Actions for {$title}"))
        ->assertVisible($sheet)
        ->wait(0.5);

    $box = boxOf($page, $sheet);

    expect([$box['x'], $box['width'], round($box['y'] + $box['height'])])->toEqual([0, 430, 932]);

    $page->assertAttribute("{$sheet} >> ".byRole('menuitem', $from), 'aria-disabled', 'true')
        ->click("{$sheet} >> ".byRole('menuitem', $to))
        ->assertSee("Moved to {$to}")
        ->assertSeeIn("main section[aria-label=\"{$to}\"]", $title)
        ->assertMissing($sheet)
        ->assertNoJavaScriptErrors();

    expect(boardColumnValue($record, $fieldCode))->toBe($ids[1]);
})->with('stage order boards');

it('swaps the open preview for the next card instead of stacking a second one', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $ids = boardStageOptionIds(Opportunity::class, OpportunityField::STAGE->value);
    $first = boardRecord($user, Opportunity::class, OpportunityField::STAGE->value, $ids[0], ['name' => 'Rooftop pilot']);
    $second = boardRecord($user, Opportunity::class, OpportunityField::STAGE->value, $ids[1], ['name' => 'Fleet renewal']);
    $open = fn (Opportunity $record): string => boardCard($record).' >> [data-preview-trigger]';

    $page = openBoard($user, 'opportunities/board', 1920, height: 1080)
        ->hover(boardCard($first))
        ->click($open($first))
        ->assertSeeIn('[data-slot="record-preview"]', 'Rooftop pilot')
        ->hover(boardCard($second))
        ->click($open($second))
        ->assertSeeIn('[data-slot="record-preview"]', 'Fleet renewal')
        ->assertDontSeeIn('[data-slot="record-preview"]', 'Rooftop pilot')
        ->wait(0.3)
        ->assertCount('[data-slot="record-preview"]', 1)
        ->assertScript('[...document.querySelectorAll("[data-previewed]")].map((card) => card.dataset.card)', [(string) $second->getKey()])
        ->assertNoJavaScriptErrors();
});

it('still moves a card between columns after the columns were reordered', function (string $model, string $fieldCode, string $path, CrmEntity $entity): void {
    $user = User::factory()->withWorkspace()->create();
    $ids = boardStageOptionIds($model, $fieldCode);
    $record = boardRecord($user, $model, $fieldCode, $ids[0]);

    $page = openBoard($user, $path)->assertVisible(boardCard($record));

    dragOnBoard($page, boardHeading($ids[2]), boardHeading($ids[0]));
    waitForStoredStageOrder($page, $user, $entity, [$ids[2], $ids[0], $ids[1], ...array_slice($ids, 3)]);

    dragOnBoard($page, boardCard($record), boardCell($ids[1]));
    waitForColumnValue($page, $record, $fieldCode, $ids[1]);

    $page->assertVisible(boardCell($ids[1]).' >> '."[data-card=\"{$record->getKey()}\"]")
        ->assertNoJavaScriptErrors();
})->with('stage order boards');

it('moves a stage from its menu, keeps focus on its menu button and disables the moves with nowhere to go', function (int $width, int $height): void {
    $user = User::factory()->withWorkspace()->create();
    $ids = boardStageOptionIds(Opportunity::class, OpportunityField::STAGE->value);
    $menu = fn (string $id): string => boardSettings(byRole('button', 'Actions for '.boardStage($id)->name));
    $moved = [$ids[1], $ids[0], ...array_slice($ids, 2)];

    $page = visitAs($user, "/app/{$user->ownedWorkspaces()->first()->slug}/opportunities/board", $width, $height);

    $width < 640 ? openPhoneTool($page, 'fields') : $page->click('[data-view-settings]');

    $page->click(boardSettings('[data-board-setting="columns"]'))
        ->click($menu($ids[0]))
        ->assertVisible('internal:role=menuitem[name="Move up"s][disabled=true]')
        ->click('internal:role=menuitem[name="Move down"s][disabled=false]');

    waitForStoredStageOrder($page, $user, CrmEntity::Opportunity, $moved);

    $page->assertScript(BOARD_SETTINGS_ROWS, $moved)
        ->assertScript(focusedName(), 'Actions for '.boardStage($ids[0])->name)
        ->click($menu(last($ids)))
        ->assertVisible('internal:role=menuitem[name="Move down"s][disabled=true]')
        ->assertNoJavaScriptErrors();
})->with(['desktop' => [1440, 900], 'phone' => [390, 844]]);

it('keeps the board view settings usable on a 390px phone', function (string $model, string $fieldCode, string $path, CrmEntity $entity): void {
    $user = User::factory()->withWorkspace()->create();
    $ids = boardStageOptionIds($model, $fieldCode);
    $moved = [$ids[1], $ids[0], ...array_slice($ids, 2)];
    $row = fn (string $id): string => boardSettings("[data-drag-key=\"{$id}\"]");

    $page = visitAs($user, "/app/{$user->ownedWorkspaces()->first()->slug}/{$path}", 390, 844);

    openPhoneTool($page, 'fields')->assertVisible(byRole('group', 'Board view settings'))->wait(0.5);

    $box = boxOf($page, byRole('group', 'Board view settings'));

    expect([$box['x'], $box['width'], round($box['y'] + $box['height'])])->toEqual([0, 390, 844])
        ->and($box['y'])->toBeGreaterThan(0);

    $page->click(boardSettings('[data-board-setting="columns"]'))->assertVisible($row($ids[1]));
    $page->page()->locator($row($ids[0]).' > button >> nth=0')->dragTo($page->page()->locator($row($ids[1])), ['steps' => 10, 'targetPosition' => ['x' => 20, 'y' => 44]]);
    waitForStoredStageOrder($page, $user, $entity, $moved);

    $page->assertScript(BOARD_SETTINGS_ROWS, $moved)
        ->assertScript(PHONE_STAGES, array_map(fn (string $id): string => boardStage($id)->name, $moved))
        ->assertNoJavaScriptErrors();
})->with('stage order boards');

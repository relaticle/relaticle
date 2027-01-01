<?php

declare(strict_types=1);

use App\Domain\Boards\Actions\MoveCard;
use App\Enums\CrmEntity;
use App\Models\Opportunity;
use App\Models\Task;
use App\Models\User;
use App\Web\Boards\Controllers\BoardColumnController;
use Pest\Browser\Api\AwaitableWebpage;

mutates(BoardColumnController::class, MoveCard::class);
pest()->group('webkit');

const CONFETTI_PROBE = '(() => { const probe = window.confettiProbe = { seen: 0, gone: false, told: [] }; const isCanvas = (node) => node.dataset?.boardConfetti !== undefined; new MutationObserver((records) => records.forEach((record) => { record.addedNodes.forEach((node) => { if (isCanvas(node)) { probe.seen++; probe.seenAt = performance.now(); } else if (node.matches?.("[data-slot=toast]") || node.querySelector?.("[data-slot=toast]")) { probe.told.push(performance.now()); } }); record.removedNodes.forEach((node) => { if (isCanvas(node)) { probe.gone = true; probe.goneAt = performance.now(); } }); })).observe(document.body, { childList: true, subtree: true }); return true; })()';

const CONFETTI_PAINTED_PER_SIDE = '(() => { const canvas = document.querySelector("canvas[data-board-confetti]"); const pixels = canvas.getContext("2d").getImageData(0, Math.floor(canvas.height * 0.15), canvas.width, Math.floor(canvas.height * 0.35)).data; const painted = [0, 0]; for (let at = 3; at < pixels.length; at += 8) { if (pixels[at] > 0) { painted[((at - 3) / 4) % canvas.width < canvas.width / 2 ? 0 : 1]++; } } return painted; })()';

function celebrateStages(string ...$ids): void
{
    foreach ($ids as $id) {
        boardStage($id)->update(['settings' => ['celebrate' => true]]);
    }
}

function openCardMenu(AwaitableWebpage $page, Task|Opportunity $record): AwaitableWebpage
{
    return $page->hover(boardCard($record))
        ->click(boardCard($record).' >> '.byRole('button', 'Actions for '.($record->title ?? $record->name)));
}

function moveCardFromItsMenu(AwaitableWebpage $page, Task|Opportunity $record, string $stage): AwaitableWebpage
{
    return openCardMenu($page, $record)
        ->click(byRole('menuitem', 'Move to'))
        ->click(byRole('radio', boardStage($stage)->name))
        ->assertSee('Moved to '.boardStage($stage)->name)
        ->assertVisible(boardCell($stage)." [data-card=\"{$record->getKey()}\"]");
}

/**
 * @return array{0: int, 1: int}
 */
function confettiRisenPerSide(AwaitableWebpage $page): array
{
    for ($attempt = 0; $attempt < 50 && array_sum($page->script(CONFETTI_PAINTED_PER_SIDE)) < 3000; $attempt++) {
        $page->wait(0.1);
    }

    return $page->script(CONFETTI_PAINTED_PER_SIDE);
}

function waitForConfettiToEnd(AwaitableWebpage $page): void
{
    for ($attempt = 0; $attempt < 100 && ! $page->script('window.confettiProbe.gone'); $attempt++) {
        $page->wait(0.1);
    }

    $page->assertScript('window.confettiProbe.gone', true)
        ->assertScript('document.querySelectorAll("[data-board-confetti]").length', 0);
}

it('fires confetti for the mover when a card lands in a stage with confetti on, and nowhere else', function (string $model, string $fieldCode, string $path, CrmEntity $entity): void {
    $user = User::factory()->withWorkspace()->create();
    $ids = boardStageOptionIds($model, $fieldCode);
    $record = boardRecord($user, $model, $fieldCode, $ids[0]);

    $page = openStageMenu(openBoard($user, $path), $ids[1])
        ->click('[role=dialog] >> '.byRole('switch', 'Fire confetti when a card moves into this '.($entity === CrmEntity::Task ? 'status' : 'stage')));
    waitForPage($page, fn (): bool => boardStage($ids[1])->settings->celebrate === true);

    expect(boardStage($ids[1])->settings->celebrate)->toBeTrue();

    $page->keys(':focus', 'Escape')
        ->assertMissing(byRole('dialog', boardStage($ids[1])->name))
        ->assertScript(CONFETTI_PROBE, true);

    moveCardFromItsMenu($page, $record, $ids[1])
        ->assertScript('window.confettiProbe.seen', 1)
        ->assertScript('document.querySelectorAll("canvas[data-board-confetti]").length', 1);

    [$left, $right] = confettiRisenPerSide($page);

    expect(min($left, $right) / max($left, $right, 1))->toBeGreaterThan(0.4);

    waitForConfettiToEnd($page);
    waitForColumnValue($page, $record, $fieldCode, $ids[1]);

    moveCardFromItsMenu($page, $record, $ids[0])
        ->wait(1)
        ->assertScript('window.confettiProbe.seen', 1)
        ->assertNoJavaScriptErrors();
    waitForColumnValue($page, $record, $fieldCode, $ids[0]);
})->with('stage order boards');

it('fires no confetti when the reader asks for reduced motion', function (string $model, string $fieldCode, string $path): void {
    $user = User::factory()->withWorkspace()->create();
    $ids = boardStageOptionIds($model, $fieldCode);
    $record = boardRecord($user, $model, $fieldCode, $ids[0]);
    celebrateStages($ids[1]);

    $page = openBoard($user, $path)->assertScript(CONFETTI_PROBE, true);
    $page->script('(() => { const ask = window.matchMedia.bind(window); window.matchMedia = (query) => query.includes("prefers-reduced-motion") ? { ...ask(query), matches: true } : ask(query); return true; })()');

    moveCardFromItsMenu($page, $record, $ids[1])
        ->wait(1)
        ->assertScript('window.confettiProbe.seen', 0)
        ->assertNoJavaScriptErrors();
})->with('stage order boards');

it('scatters under a swiping pointer, ends with the canvas removed, and keeps the board clickable meanwhile', function (string $model, string $fieldCode, string $path): void {
    $user = User::factory()->withWorkspace()->create();
    $ids = boardStageOptionIds($model, $fieldCode);
    $record = boardRecord($user, $model, $fieldCode, $ids[0]);
    celebrateStages($ids[1]);

    $page = openBoard($user, $path)->assertScript(CONFETTI_PROBE, true);

    moveCardFromItsMenu($page, $record, $ids[1])
        ->assertScript('getComputedStyle(document.querySelector("[data-board-confetti]")).pointerEvents', 'none')
        ->assertScript('(async () => { for (let step = 0; step < 20; step++) { window.dispatchEvent(new PointerEvent("pointermove", { clientX: 100 + step * 60, clientY: 300 + step * 10, pointerType: step % 2 ? "touch" : "mouse" })); await new Promise((resolve) => setTimeout(resolve, 16)); } return true; })()', true);

    openCardMenu($page, $record)
        ->assertVisible(byRole('menuitem', 'Move to'))
        ->assertScript('window.confettiProbe.seen', 1)
        ->assertScript('window.confettiProbe.gone', false);

    waitForConfettiToEnd($page);
    $page->assertNoJavaScriptErrors();
})->with('stage order boards');

it('adds a second win during a burst to the same canvas and keeps it going', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $ids = boardStageOptionIds(Opportunity::class, 'stage');
    $record = boardRecord($user, Opportunity::class, 'stage', $ids[0]);
    celebrateStages($ids[1], $ids[2]);

    $page = openBoard($user, 'opportunities/board')->assertScript(CONFETTI_PROBE, true);

    moveCardFromItsMenu($page, $record, $ids[1])
        ->assertScript('performance.now() - window.confettiProbe.seenAt > 1000', true);
    moveCardFromItsMenu($page, $record, $ids[2]);
    waitForConfettiToEnd($page);

    expect($page->script('window.confettiProbe.seen'))->toBe(1)
        ->and($page->script('window.confettiProbe.goneAt - window.confettiProbe.told[1]'))->toBeGreaterThan(3600);

    $page->assertNoJavaScriptErrors();
});

it('fires confetti on a drag into a stage with confetti on, flat and with lanes', function (string $model, string $fieldCode, string $path, string $lanes): void {
    $user = User::factory()->withWorkspace()->create();
    $ids = boardStageOptionIds($model, $fieldCode);
    $record = boardRecord($user, $model, $fieldCode, $ids[0]);
    celebrateStages($ids[0], $ids[1]);

    $page = openBoard($user, $path)->assertScript(CONFETTI_PROBE, true);

    dragOnBoard($page, boardCard($record), boardCell($ids[1]));
    $page->assertScript('window.confettiProbe.seen', 1);
    waitForConfettiToEnd($page);

    groupBoardIntoLanes($page, $lanes);

    dragOnBoard($page, boardCard($record), boardCell($ids[0], $page->script("document.querySelector('".boardCard($record)."').closest('[data-lane]').dataset.lane")));
    $page->assertScript('window.confettiProbe.seen', 2)
        ->assertNoJavaScriptErrors();
})->with([
    'tasks' => [Task::class, 'status', 'tasks/board', 'Assignee'],
    'opportunities' => [Opportunity::class, 'stage', 'opportunities/board', 'Company'],
]);

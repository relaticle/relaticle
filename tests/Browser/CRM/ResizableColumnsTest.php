<?php

declare(strict_types=1);

use App\Enums\CrmEntity;
use App\Models\Company;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Support\ColumnWidth;
use App\Web\Records\Controllers\RecordTableController;
use Pest\Browser\Api\AwaitableWebpage;

mutates(RecordTableController::class);

beforeEach(function (): void {
    $this->withVite();

    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->ownedWorkspaces()->first();
    Company::factory()->recycle([$this->user, $this->workspace])->count(3)->create();
});

function resizeHandle(string $column): string
{
    return columnHeader($column).' [data-column-resize]';
}

function headerWidth(string $column): string
{
    return sprintf('document.querySelector(`%s`).offsetWidth', columnHeader($column));
}

/**
 * @param  array<int, int>  $moves
 */
function dragColumnEdge(string $column, array $moves, string $pointerType = 'mouse'): string
{
    return sprintf(<<<'JS'
        (() => {
            const handle = document.querySelector(`%s`);
            const box = handle.getBoundingClientRect();
            const x = box.left + box.width / 2;
            const moves = %s;
            const pointer = (type, clientX, on = document) => on.dispatchEvent(new PointerEvent(type, { bubbles: true, button: 0, pointerId: 1, isPrimary: true, pointerType: %s, clientX, clientY: box.top + box.height / 2 }));
            pointer('pointerdown', x, handle);
            moves.forEach((by) => pointer('pointermove', x + by));
            pointer('pointerup', x + moves.at(-1));
            return true;
        })();
    JS, resizeHandle($column), json_encode($moves), json_encode($pointerType));
}

/**
 * @return array{guide: int, marked: bool, readout: bool}
 */
function feedbackWhileResizing(AwaitableWebpage $page, string $column): array
{
    return $page->script(sprintf(<<<'JS'
        (async () => {
            const box = document.querySelector('[data-table-box]');
            const handle = document.querySelector(`%s`);
            const { left, width, top, height } = handle.getBoundingClientRect();
            const x = left + width / 2;
            const before = [...box.children];
            const pointer = (type, clientX, on = document) => on.dispatchEvent(new PointerEvent(type, { bubbles: true, button: 0, pointerId: 1, isPrimary: true, pointerType: 'mouse', clientX, clientY: top + height / 2 }));
            pointer('pointerdown', x, handle);
            pointer('pointermove', x + 40);
            await new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve)));
            const guide = [...box.children].find((element) => !before.includes(element) && element.checkVisibility());
            const feedback = {
                guide: guide ? Math.round(Math.abs(guide.getBoundingClientRect().left + 1 - handle.closest('th').getBoundingClientRect().right)) : -1,
                marked: handle.hasAttribute('data-resizing'),
                readout: [...document.body.querySelectorAll('*')].some((element) => element.children.length === 0 && /^\s*\d+\s*px\s*$/.test(element.textContent) && element.checkVisibility()),
            };
            pointer('pointerup', x + 40);
            return feedback;
        })();
    JS, resizeHandle($column)));
}

function pageScrollsVertically(): string
{
    return '[document.scrollingElement, document.querySelector("main")].some((element) => element.scrollHeight > element.clientHeight + 1)';
}

/**
 * @return array{belowFold: bool, atTheEnd: bool, spansTheTable: bool}
 */
function paginationPlace(AwaitableWebpage $page): array
{
    $box = boxOf($page, '[data-table-box]');
    $pagination = boxOf($page, byRole('navigation', 'Pagination navigation'));

    return [
        'belowFold' => $pagination['y'] >= 900.0,
        'atTheEnd' => abs($pagination['y'] + $pagination['height'] - $box['y'] - $box['height']) <= 16.0,
        'spansTheTable' => abs($pagination['x'] - $box['x']) <= 1.0 && abs($pagination['width'] - $box['width']) <= 16.0,
    ];
}

it('resizes a column by dragging its edge and keeps the width after a reload and in another browser', function (): void {
    $path = "/app/{$this->workspace->slug}/companies";
    $page = visitAs($this->user, $path, 1440, 900)->assertPresent(resizeHandle('created_at'));
    $width = $page->script(headerWidth('created_at')) + 120;

    $page->script(dragColumnEdge('created_at', [60, 120]));
    $page->assertScript(headerWidth('created_at'), $width);
    waitForDatabase($page, fn (): bool => savedTable($this->user)?->widths === ['created_at' => $width]);

    $page->refresh()
        ->assertPresent(resizeHandle('created_at'))
        ->assertScript(headerWidth('created_at'), $width)
        ->assertNoJavaScriptErrors();

    visitAs($this->user, $path, 1440, 900)
        ->assertPresent(resizeHandle('created_at'))
        ->assertScript(headerWidth('created_at'), $width)
        ->assertNoJavaScriptErrors();
});

it('leaves no focus ring behind after a mouse resize', function (): void {
    $page = companiesTable($this->user, $this->workspace->slug);
    $width = $page->script(headerWidth('creator.name'));

    closeColumnMenu(openMenuOf($page, 'creator.name'))
        ->assertScript('document.querySelector("thead :focus-visible") !== null', true)
        ->drag(resizeHandle('creator.name'), columnHeader('created_at'))
        ->assertScript(headerWidth('creator.name').' > '.$width, true)
        ->wait(0.3)
        ->assertScript('document.querySelector(":focus-visible")', null)
        ->assertNoJavaScriptErrors();
});

it('shows the edge guideline but no pixel width while a column is resized', function (): void {
    $page = companiesTable($this->user, $this->workspace->slug);

    expect(feedbackWhileResizing($page, 'name'))->toBe(['guide' => 0, 'marked' => true, 'readout' => false]);
    $page->assertNotPresent('[data-resizing]')
        ->assertNoJavaScriptErrors();
});

it('resizes a column with a finger and shows its edge on a touch screen', function (): void {
    $this->actingAs($this->user);
    $page = $this->visit("/app/{$this->workspace->slug}/companies")->on()->iPadMini()->assertPresent(resizeHandle('name'));
    $width = $page->script(headerWidth('name'));

    $page->assertScript(sprintf('getComputedStyle(document.querySelector(`%s`), "::before").width !== "0px"', resizeHandle('name')), true);
    $page->script(dragColumnEdge('name', [60], 'touch'));
    $page->assertScript(headerWidth('name'), $width + 60)
        ->assertNoJavaScriptErrors();
});

it('stops narrowing where a long name is ellipsized clear of the resize bar and the next header', function (): void {
    rememberCompaniesTable($this->user, ['labels' => [
        'name' => 'Annual recurring revenue per account',
        'created_at' => 'Date the first contract was signed',
        'custom_attributes.domains' => 'Every domain the company owns',
    ]]);
    $page = companiesTable($this->user, $this->workspace->slug);

    foreach (['name', 'created_at', 'custom_attributes.domains'] as $column) {
        $page->script(dragColumnEdge($column, [-$page->script(headerWidth($column))]));
        $page->assertScript(headerWidth($column), ColumnWidth::MIN);

        expect($page->script(sprintf(<<<'JS'
            (() => {
                const header = document.querySelector(`%s`);
                const text = [...header.querySelectorAll('[data-column-label] span')].find((element) => element.children.length === 0 && element.textContent.trim() !== '');
                const box = text.getBoundingClientRect();
                return {
                    isReadable: box.width >= 16,
                    isCut: text.scrollWidth > text.clientWidth && getComputedStyle(text).textOverflow === 'ellipsis',
                    isClearOfBar: box.right <= header.querySelector('[data-column-resize]').getBoundingClientRect().left,
                };
            })()
        JS, columnHeader($column))))->toBe(['isReadable' => true, 'isCut' => true, 'isClearOfBar' => true]);
    }

    $page->assertNoJavaScriptErrors();
});

it('fits a column to its content on double-click, so its header name and its widest cell stay in view', function (): void {
    Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Beekeepers International Holdings']);
    $page = companiesTable($this->user, $this->workspace->slug);

    foreach (['name', 'created_at'] as $column) {
        $before = $page->script(headerWidth($column));

        $page->page()->locator(resizeHandle($column))->dblclick();
        $page->assertScript(headerWidth($column).' !== '.$before, true);

        expect($page->script(headerWidth($column)))->toBeBetween(ColumnWidth::MIN, ColumnWidth::MAX)
            ->and($page->script(sprintf(<<<'JS'
                [...document.querySelectorAll(`[data-column="%s"]`)].filter((cell) => {
                    const end = cell.getBoundingClientRect().right;
                    return [...cell.querySelectorAll('span, a, div')].filter((element) => element.children.length === 0 && element.textContent.trim() !== '').some((text) => text.scrollWidth > text.clientWidth + 1 || text.getBoundingClientRect().right > end);
                }).map((cell) => cell.textContent)
            JS, $column)))->toBe([]);
    }

    $page->assertNoJavaScriptErrors();
});

it('keeps resizing after navigating to another table and after sorting', function (): void {
    People::factory()->recycle([$this->user, $this->workspace])->count(3)->create();
    $page = companiesTable($this->user, $this->workspace->slug)
        ->click(inRole('navigation', 'Sidebar navigation', byRole('link', 'People')))
        ->assertPathIs("/app/{$this->workspace->slug}/people")
        ->assertPresent(resizeHandle('name'));
    $width = $page->script(headerWidth('name')) + 120;

    $page->script(dragColumnEdge('name', [120]));
    openMenuOf($page, 'name')
        ->click(columnMenuItem('sortAscending'))
        ->assertQueryStringHas('sort', 'name:asc')
        ->assertScript(headerWidth('name'), $width)
        ->assertScript('[...document.querySelectorAll("th[data-column]")].every((header) => header.querySelectorAll("[data-column-resize]").length === 1)', true);

    expect(feedbackWhileResizing($page, 'name'))->toBe(['guide' => 0, 'marked' => true, 'readout' => false]);
    $page->assertScript(headerWidth('name'), $width + 40)
        ->assertNoJavaScriptErrors();
});

it('keeps the table head pinned while the rows scroll', function (): void {
    Company::factory()->recycle([$this->user, $this->workspace])->count(25)->create();
    $page = companiesTable($this->user, $this->workspace->slug)->resize(1440, 700)->wait(0.3);
    $head = boxOf($page, 'thead')['y'];

    $page->script('document.querySelector("[data-table-box]").scrollTo(0, 400)');
    $page->assertScript('document.querySelector("[data-table-box]").scrollTop', 400)
        ->assertScript(sprintf('(() => { const box = document.querySelector(`%1$s`).getBoundingClientRect(); return document.elementFromPoint(box.left + 20, box.top + 20)?.closest("th") === document.querySelector(`%1$s`); })()', columnHeader('name')), true);

    expect(boxOf($page, 'thead')['y'])->toBe($head)->toBe(boxOf($page, '[data-table-box]')['y']);
    $page->assertNoJavaScriptErrors();
});

it('puts the horizontal scrollbar at the bottom of the screen with few records', function (): void {
    $page = companiesTable($this->user, $this->workspace->slug);
    $box = boxOf($page, '[data-table-box]');

    expect($box['y'] + $box['height'])->toBeGreaterThanOrEqual(899.0)->toBeLessThanOrEqual(900.0);
    $page->assertScript('(() => { const box = document.querySelector("[data-table-box]"); return box.scrollWidth > box.clientWidth && ["auto", "scroll"].includes(getComputedStyle(box).overflowX); })()', true)
        ->assertScript(pageScrollsVertically(), false)
        ->assertNoJavaScriptErrors();
});

it('puts the pagination after the last row while the horizontal scrollbar stays at the bottom of the screen', function (): void {
    Company::factory()->recycle([$this->user, $this->workspace])->count(60)->create();
    $page = companiesTable($this->user, $this->workspace->slug)
        ->assertScript('document.querySelectorAll("tbody tr").length', 25)
        ->assertScript(pageScrollsVertically(), false);
    $box = boxOf($page, '[data-table-box]');

    expect($box['y'] + $box['height'])->toBeGreaterThanOrEqual(899.0)->toBeLessThanOrEqual(900.0)
        ->and(paginationPlace($page))->toBe(['belowFold' => true, 'atTheEnd' => false, 'spansTheTable' => true]);

    $page->script('(() => { const box = document.querySelector("[data-table-box]"); box.scrollTo(box.scrollWidth, box.scrollHeight); })()');
    $page->assertScript('document.querySelector("[data-table-box]").scrollLeft > 0', true);

    expect(paginationPlace($page))->toBe(['belowFold' => false, 'atTheEnd' => true, 'spansTheTable' => true]);
    $page->assertNoJavaScriptErrors();
});

it('keeps the pagination on a page past the last record', function (): void {
    Company::factory()->recycle([$this->user, $this->workspace])->count(30)->create();

    visitAs($this->user, "/app/{$this->workspace->slug}/companies?page=9", 1440, 900)
        ->assertNotPresent('tbody tr')
        ->assertVisible(byRole('navigation', 'Pagination navigation'))
        ->click(inRole('navigation', 'Pagination navigation', byRole('button', 'Go to page 1')))
        ->assertScript('document.querySelectorAll("tbody tr").length', 25)
        ->assertNoJavaScriptErrors();
});

it('keeps the pagination below the rows on a phone, and the page where it is when a sort changes', function (): void {
    Company::factory()->recycle([$this->user, $this->workspace])->count(30)->create();
    $page = visitAs($this->user, "/app/{$this->workspace->slug}/companies", 390, 844);
    $last = boxOf($page, 'internal:role=list[name="companies"s] >> internal:role=listitem >> nth=-1');

    expect(boxOf($page, byRole('navigation', 'Pagination navigation'))['y'])->toBeGreaterThanOrEqual($last['y'] + $last['height']);

    openPhoneTool($page, 'sort')
        ->click(inRole('listbox', 'Sort by', byRole('option', 'Company')))
        ->assertQueryStringHas('sort', 'name:asc')
        ->wait(0.5)
        ->assertScript('Math.round(scrollY)', 0)
        ->assertNoJavaScriptErrors();
});

it('keeps the empty state inside the table area', function (): void {
    $page = visitAs($this->user, "/app/{$this->workspace->slug}/tasks", 1440, 900)
        ->assertVisible(byRole('heading', 'No tasks'))
        ->assertScript(pageScrollsVertically(), false);
    $heading = boxOf($page, byRole('heading', 'No tasks'));

    expect($heading['y'])->toBeGreaterThan(300.0)->toBeLessThan(700.0);
    $page->assertNoJavaScriptErrors();
});

it('resizes a column by the dragged amount when the table is narrower than the screen', function (): void {
    $page = companiesTable($this->user, $this->workspace->slug)
        ->resize(2200, 900)
        ->assertScript('(() => { const box = document.querySelector("[data-table-box]"); return box.scrollWidth <= box.clientWidth; })()', true);
    $width = $page->script(headerWidth('accountOwner.name'));

    $page->script(dragColumnEdge('accountOwner.name', [120]));
    $page->assertScript(headerWidth('accountOwner.name'), $width + 120);

    $page->script(dragColumnEdge('accountOwner.name', [-60]));
    $page->assertScript(headerWidth('accountOwner.name'), $width + 60)
        ->assertNoJavaScriptErrors();
});

it('keeps a width when the table is sorted straight after the drag', function (): void {
    $page = companiesTable($this->user, $this->workspace->slug);
    $width = $page->script(headerWidth('created_at')) + 120;
    $page->script(slowRequest('PUT', '/companies/table', answerAfter: 600));

    openMenuOf($page, 'name')->script(dragColumnEdge('created_at', [120]));
    openMenuOf($page, 'name')
        ->click(columnMenuItem('sortAscending'))
        ->assertQueryStringHas('sort', 'name:asc')
        ->assertNotPresent('[aria-busy=true]')
        ->assertScript(headerWidth('created_at'), $width)
        ->assertNoJavaScriptErrors();

    expect(savedTable($this->user))->widths->toBe(['created_at' => $width])->sort->toBe('name:asc');
});

it('keeps a dragged width on a column that sets its own width, and the last column gives up the space', function (): void {
    People::factory()->recycle([$this->user, $this->workspace])->create();
    hideListColumns($this->user, $this->workspace, CrmEntity::People, 'custom_attributes.phone_number', 'custom_attributes.linkedin');
    $emails = 'custom_attributes.emails';
    $lastWidth = 'document.querySelector("thead th:last-child").offsetWidth';
    $page = visitAs($this->user, "/app/{$this->workspace->slug}/people", 1920, 900)->assertPresent(resizeHandle($emails));
    $width = $page->script(headerWidth($emails));
    $last = $page->script($lastWidth);

    expect($width)->not->toBe(ColumnWidth::DEFAULT);

    $page->script(dragColumnEdge($emails, [100]));
    $page->assertScript(headerWidth($emails), $width + 100)
        ->assertScript($lastWidth, $last - 100);
    waitForDatabase($page, fn (): bool => savedTable($this->user)->widths === [$emails => $width + 100]);

    $page->refresh()
        ->assertPresent(resizeHandle($emails))
        ->assertScript(headerWidth($emails), $width + 100)
        ->assertScript($lastWidth, $last - 100)
        ->assertNoJavaScriptErrors();
});

it('releases a column at the last pointer position when several moves land in one frame', function (): void {
    $page = companiesTable($this->user, $this->workspace->slug);
    $width = $page->script(headerWidth('created_at')) + 90;

    $page->script(dragColumnEdge('created_at', [20, 60, 140, 90]));
    $page->assertScript(headerWidth('created_at'), $width);
    waitForDatabase($page, fn (): bool => savedTable($this->user) !== null);

    expect(savedTable($this->user)?->widths)->toBe(['created_at' => $width]);
    $page->assertNotPresent('[aria-busy=true]')
        ->assertScript(headerWidth('created_at'), $width)
        ->assertNoJavaScriptErrors();
});

it('ends a text value cut by its column width with an ellipsis', function (): void {
    $title = 'Send the updated proposal to the procurement team before Friday';
    Task::factory()->recycle([$this->user, $this->workspace])->create(['title' => $title]);

    visitAs($this->user, "/app/{$this->workspace->slug}/tasks", 1440, 900)
        ->assertSee($title)
        ->assertScript('(() => { const text = [...document.querySelectorAll(`td[data-column="title"] *`)].find((element) => element.children.length === 0 && element.textContent.trim() !== ""); return text.scrollWidth > text.clientWidth && getComputedStyle(text).textOverflow === "ellipsis" && text.getBoundingClientRect().right <= text.closest("td").getBoundingClientRect().right; })()', true)
        ->assertNoJavaScriptErrors();
});

<?php

declare(strict_types=1);

use App\Enums\CrmEntity;
use App\Models\Company;
use App\Models\TablePreference;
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

function dragHeader(string $column, string $overColumn, string $finish = 'drop', int $dropBelow = 0): string
{
    return sprintf(<<<'JS'
        (async () => {
            const header = document.querySelector(`%s`);
            const target = document.querySelector(`%s`);
            const grip = header.querySelector('[data-column-menu-trigger]');
            const over = target.getBoundingClientRect();
            const start = grip.getBoundingClientRect();
            const x = over.left + over.width * 0.25;
            const y = start.top + start.height / 2;
            const pointer = (type, clientX, clientY, on = document) => on.dispatchEvent(new PointerEvent(type, { bubbles: true, button: 0, pointerId: 1, isPrimary: true, pointerType: 'mouse', clientX, clientY }));
            pointer('pointerdown', start.left + 2, y, grip);
            pointer('pointermove', start.left + 12, y);
            pointer('pointermove', x, y);
            await new Promise(requestAnimationFrame);
            const lifted = document.querySelector('body > div[inert]');
            const originals = [...header.closest('table').querySelectorAll(`td[data-column="${header.dataset.column}"]`), header];
            const copies = [...(lifted?.children ?? [])];
            const media = (element) => element.querySelectorAll('svg, img').length;
            const mid = {
                ghost: lifted !== null && lifted.checkVisibility(),
                copy: copies.length === originals.length && originals.every((original, index) => copies[index].offsetHeight === original.offsetHeight && copies[index].textContent.trim() === original.textContent.trim() && media(copies[index]) === media(original)),
                shifted: target.style.transform !== '',
                dragging: header.hasAttribute('data-dragged'),
            };
            if (%s === 'escape') {
                document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
                pointer('pointerup', x, y);
            } else {
                pointer('pointerup', x, y + %d);
            }
            return mid;
        })();
    JS, columnHeader($column), columnHeader($overColumn), json_encode($finish), $dropBelow);
}

function dragHeaderBy(string $column, string $neighbour, float $share): string
{
    return sprintf(<<<'JS'
        (() => {
            const grip = document.querySelector(`%s`);
            const neighbour = document.querySelector(`%s`).getBoundingClientRect();
            const start = grip.getBoundingClientRect();
            const x = start.left + 2;
            const y = start.top + start.height / 2;
            const dx = Math.sign(neighbour.left - start.left) * neighbour.width * %F;
            const pointer = (type, clientX, on = document) => on.dispatchEvent(new PointerEvent(type, { bubbles: true, button: 0, pointerId: 1, pointerType: 'mouse', clientX, clientY: y }));
            pointer('pointerdown', x, grip);
            pointer('pointermove', x + Math.sign(dx) * 10);
            pointer('pointermove', x + dx);
            pointer('pointerup', x + dx);
            return true;
        })();
    JS, columnTrigger($column), columnHeader($neighbour), $share);
}

function dragLeftovers(): string
{
    return '!!document.querySelector("[data-dragged], [data-reordering], body > div[inert]") || [...document.querySelectorAll("th, td")].some((cell) => cell.style.transform !== "")';
}

function countRequests(): string
{
    return '(() => { const { send } = XMLHttpRequest.prototype; window.sentRequests = 0; XMLHttpRequest.prototype.send = function (body) { window.sentRequests++; return send.call(this, body); }; return true; })()';
}

function pinFromMenu(AwaitableWebpage $page, string $column): AwaitableWebpage
{
    return openMenuOf($page, $column)
        ->click(columnMenuItem('pin'))
        ->assertPresent(columnHeader($column).'[data-pinned]');
}

function firstCell(string $column): string
{
    return "tbody tr:first-child td[data-column=\"{$column}\"]";
}

function leftEdges(string ...$selectors): string
{
    return '('.json_encode($selectors).').map((selector) => Math.round(document.querySelector(selector).getBoundingClientRect().left))';
}

function scrollToTheEnd(AwaitableWebpage $page): AwaitableWebpage
{
    $page->script('(() => { const box = document.querySelector("[data-table-box]"); box.scrollLeft = box.scrollWidth; return true; })()');

    return $page->assertScript('document.querySelector("[data-table-box]").scrollLeft > 0', true)
        ->assertPresent('table[data-scrolled]');
}

function isOnTop(string $selector): string
{
    return sprintf('(() => { const cell = document.querySelector(`%s`); const box = cell.getBoundingClientRect(); return cell.contains(document.elementFromPoint(box.left + box.width / 2, box.top + box.height / 2)); })()', $selector);
}

it('drops a dragged header before another and keeps the order after a reload', function (): void {
    $page = companiesTable($this->user, $this->workspace->slug);
    $order = $page->script(headerOrder());
    $last = array_pop($order);
    array_splice($order, 1, 0, $last);

    $page->script(dragHeader($last, $order[2]));
    $page->assertScript(headerOrder(), $order)
        ->assertScript(dragLeftovers(), false);
    waitForDatabase($page, fn (): bool => savedTable($this->user) !== null);

    $page->refresh()
        ->assertPresent(columnTrigger('created_at'))
        ->assertScript(headerOrder(), $order)
        ->assertNoJavaScriptErrors();
});

it('lifts the header and slides the other columns aside mid-drag', function (): void {
    $page = companiesTable($this->user, $this->workspace->slug);

    expect($page->script(dragHeader('created_at', 'accountOwner.name', finish: 'escape')))
        ->toBe(['ghost' => true, 'copy' => true, 'shifted' => true, 'dragging' => true]);
    $page->assertScript(dragLeftovers(), false)
        ->assertNoJavaScriptErrors();
});

it('drags the title column and drops another column before it', function (): void {
    $page = companiesTable($this->user, $this->workspace->slug);

    $page->script(dragHeader('name', 'accountOwner.name'));
    $page->assertScript(headerOrder().'.slice(0, 2)', ['accountOwner.name', 'name']);

    $page->script(dragHeader('created_at', 'name'));
    $page->assertScript(headerOrder().'.slice(0, 3)', ['accountOwner.name', 'created_at', 'name'])
        ->assertScript(dragLeftovers(), false)
        ->assertNoJavaScriptErrors();
});

it('sends nothing for a drag released in place, outside the header row, or cancelled with Escape', function (): void {
    $page = companiesTable($this->user, $this->workspace->slug);
    $order = $page->script(headerOrder());
    $page->script(countRequests());

    $page->script(dragHeaderBy('creator.name', 'created_at', 0.2));
    $page->script(dragHeader('creator.name', 'accountOwner.name', dropBelow: 600));
    $page->script(dragHeader('creator.name', 'accountOwner.name', finish: 'escape'));
    $page->wait(1)
        ->assertScript('window.sentRequests', 0)
        ->assertScript(headerOrder(), $order)
        ->assertScript(dragLeftovers(), false);

    $page->script(dragHeader('creator.name', 'accountOwner.name'));
    $page->assertScript('window.sentRequests', 1)
        ->assertNoJavaScriptErrors();
});

it('does not start a drag from the resize handle', function (): void {
    $page = companiesTable($this->user, $this->workspace->slug);
    $width = boxOf($page, columnHeader('created_at'))['width'];

    $sawDrag = $page->script(sprintf(<<<'JS'
        (() => {
            const handle = document.querySelector(`%s [data-column-resize]`);
            const box = handle.getBoundingClientRect();
            const x = box.left + box.width / 2;
            const pointer = (type, clientX, on = document) => on.dispatchEvent(new PointerEvent(type, { bubbles: true, button: 0, pointerId: 1, pointerType: 'mouse', clientX, clientY: box.top + box.height / 2 }));
            pointer('pointerdown', x, handle);
            pointer('pointermove', x + 60);
            const sawDrag = document.querySelector('[data-dragged], body > div[inert]') !== null;
            pointer('pointerup', x + 60);
            return sawDrag;
        })();
    JS, columnHeader('created_at')));

    expect($sawDrag)->toBeFalse();
    $page->assertScript(sprintf('document.querySelector(`%s`).offsetWidth', columnHeader('created_at')), (int) $width + 60)
        ->assertNoJavaScriptErrors();
});

it('scrolls the table sideways while a header is dragged against its edge', function (): void {
    $page = companiesTable($this->user, $this->workspace->slug)->resize(900, 900)->wait(0.3);

    $page->script(sprintf(<<<'JS'
        (() => {
            const grip = document.querySelector(`%s`);
            const start = grip.getBoundingClientRect();
            const edge = document.querySelector('[data-table-box]').getBoundingClientRect().right - 8;
            const y = start.top + start.height / 2;
            const pointer = (type, clientX, on = document) => on.dispatchEvent(new PointerEvent(type, { bubbles: true, button: 0, pointerId: 1, pointerType: 'mouse', clientX, clientY: y }));
            pointer('pointerdown', start.left + 2, grip);
            pointer('pointermove', start.left + 20);
            pointer('pointermove', edge);
            window.releaseDrag = () => pointer('pointerup', edge);
            return true;
        })();
    JS, columnTrigger('accountOwner.name')));

    waitUntil($page, 'document.querySelector("[data-table-box]").scrollLeft > 100');
    $page->script('window.releaseDrag()');

    $page->assertScript(headerOrder().'.indexOf("accountOwner.name") > 3', true)
        ->assertScript(dragLeftovers(), false)
        ->assertNoJavaScriptErrors();
});

it('swaps with a neighbour on either side once the dragged column covers half of it', function (): void {
    $page = companiesTable($this->user, $this->workspace->slug);
    $order = $page->script(headerOrder());

    $page->script(dragHeaderBy('creator.name', 'created_at', 0.4));
    $page->wait(0.5)->assertScript(headerOrder(), $order);

    $page->script(dragHeaderBy('creator.name', 'created_at', 0.6));
    $page->assertScript(headerOrder().'.slice(0, 4)', ['name', 'accountOwner.name', 'created_at', 'creator.name']);

    $page->script(dragHeaderBy('creator.name', 'created_at', 0.6));
    $page->assertScript(headerOrder(), $order)
        ->assertNoJavaScriptErrors();
});

it('focuses the title column after hiding the last column beside it by keyboard', function (): void {
    hideListColumns($this->user, $this->workspace, CrmEntity::Company, 'accountOwner.name', 'creator.name', 'updated_at', 'custom_attributes.icp', 'custom_attributes.domains', 'custom_attributes.linkedin');
    $page = companiesTable($this->user, $this->workspace->slug)
        ->assertScript(headerOrder(), ['name', 'created_at'])
        ->keys(columnTrigger('created_at'), 'Enter');

    waitUntil($page, menuItemFocused())
        ->keys(':focus', ['End', 'Enter'])
        ->assertScript(headerOrder(), ['name'])
        ->assertFocused(columnTrigger('name'))
        ->assertNoJavaScriptErrors();
});

it('pins a column from its menu and keeps the pin after a reload', function (): void {
    $page = pinFromMenu(companiesTable($this->user, $this->workspace->slug), 'created_at')
        ->assertScript(headerOrder().'.slice(0, 2)', ['created_at', 'name'])
        ->assertNotPresent(columnHeader('name').'[data-pinned]');
    waitForDatabase($page, fn (): bool => savedTable($this->user)?->pinned === ['created_at']);

    $page->refresh()
        ->assertPresent(columnHeader('created_at').'[data-pinned]')
        ->assertScript(headerOrder().'.slice(0, 2)', ['created_at', 'name']);

    openMenuOf($page, 'created_at')
        ->assertScript(visibleMenuItems(), ['Sort ascending', 'Sort descending', 'Unpin', 'Edit column label', 'Hide from view'])
        ->assertNoJavaScriptErrors();
});

it('pins the title column like any other and unpins a column from its lock', function (): void {
    $page = pinFromMenu(pinFromMenu(companiesTable($this->user, $this->workspace->slug), 'name'), 'created_at')
        ->assertScript(headerOrder().'.slice(0, 2)', ['name', 'created_at'])
        ->click(columnHeader('created_at').' [data-column-label] > svg');

    waitUntil($page, menuItemFocused())
        ->click(columnMenuItem('unpin'))
        ->assertNotPresent(columnHeader('created_at').'[data-pinned]')
        ->assertPresent(columnHeader('name').'[data-pinned]')
        ->assertNoJavaScriptErrors();
});

it('never drags a pinned column or drops another among the pins', function (): void {
    rememberCompaniesTable($this->user, ['pinned' => ['created_at']]);
    $page = companiesTable($this->user, $this->workspace->slug)->assertScript(headerOrder().'[0]', 'created_at');
    $order = $page->script(headerOrder());
    $last = end($order);

    expect($page->script(dragHeader('created_at', $last)))->toBe(['ghost' => false, 'copy' => false, 'shifted' => false, 'dragging' => false]);

    $page->script(dragHeader($last, 'created_at'));
    $page->assertScript(headerOrder().'.slice(0, 3)', ['created_at', $last, 'name'])
        ->assertNoJavaScriptErrors();
});

it('offers no way to move a pinned column from view settings or its header', function (): void {
    rememberCompaniesTable($this->user, ['pinned' => ['created_at']]);

    openViewSettings(companiesTable($this->user, $this->workspace->slug))
        ->assertScript(settingsOrder().'.slice(0, 2)', ['created_at', 'name'])
        ->assertVisible(settingsRow('created_at', '[title=Pinned]'))
        ->assertNotPresent(settingsRow('created_at', 'button[aria-hidden=true]'))
        ->assertVisible(settingsRow('name', 'button[aria-hidden=true]'))
        ->assertScript(sprintf('getComputedStyle(document.querySelector(`%s`)).cursor', columnHeader('name')), 'move')
        ->assertScript(sprintf('getComputedStyle(document.querySelector(`%s`)).cursor !== "move"', columnHeader('created_at')), true)
        ->assertNoJavaScriptErrors();
});

it('keeps pinned columns in place while the table scrolls sideways', function (): void {
    rememberCompaniesTable($this->user, ['widths' => ['accountOwner.name' => 700, 'creator.name' => 700], 'pinned' => ['name', 'created_at']]);
    $edges = leftEdges('tbody tr:first-child td:first-child', columnHeader('name'), firstCell('name'), columnHeader('created_at'), firstCell('created_at'));
    $page = companiesTable($this->user, $this->workspace->slug);
    $before = $page->script($edges);

    scrollToTheEnd($page)
        ->assertScript($edges, $before)
        ->assertScript(isOnTop(firstCell('created_at')), true)
        ->assertScript(isOnTop(columnHeader('created_at')), true)
        ->assertNoJavaScriptErrors();
});

it('moves the pinned columns after a pinned column that is resized', function (): void {
    rememberCompaniesTable($this->user, ['widths' => ['accountOwner.name' => 700, 'creator.name' => 700], 'pinned' => ['name', 'created_at']]);
    $page = scrollToTheEnd(companiesTable($this->user, $this->workspace->slug));
    $edge = $page->script(leftEdges(firstCell('created_at')))[0];

    $page->script(sprintf(<<<'JS'
        (() => {
            const handle = document.querySelector(`%s [data-column-resize]`);
            const box = handle.getBoundingClientRect();
            const x = box.left + box.width / 2;
            const pointer = (type, clientX, on = document) => on.dispatchEvent(new PointerEvent(type, { bubbles: true, button: 0, pointerId: 1, isPrimary: true, pointerType: 'mouse', clientX, clientY: box.top + box.height / 2 }));
            pointer('pointerdown', x, handle);
            pointer('pointermove', x + 60);
            window.releaseResize = () => pointer('pointerup', x + 60);
            return true;
        })();
    JS, columnHeader('name')));
    $page->assertScript(leftEdges(firstCell('created_at')), [$edge + 60]);

    $page->script('window.releaseResize()');
    waitForDatabase($page, fn (): bool => isset(savedTable($this->user)->widths['name']));

    $page->assertNotPresent('[aria-busy=true]')
        ->assertScript(leftEdges(firstCell('created_at')), [$edge + 60])
        ->assertNoJavaScriptErrors();
});

it('keeps pins stuck while a full column still fits beside them, and else lets them scroll so the last column can be read', function (): void {
    $preference = rememberCompaniesTable($this->user, []);
    $page = companiesTable($this->user, $this->workspace->slug);

    foreach ([
        [1440, ['accountOwner.name', 'creator.name', 'created_at'], true],
        [768, ['name'], true],
        [768, ['name', 'accountOwner.name', 'creator.name'], false],
        [640, ['name', 'accountOwner.name', 'created_at'], false],
    ] as [$width, $pins, $areStuck]) {
        TablePreference::query()->withoutGlobalScopes()->findOrFail($preference->getKey())->update(['state' => [...$preference->state->toArray(), 'pinned' => $pins]]);
        $page->resize($width, 900)
            ->refresh()
            ->assertPresent(columnHeader(end($pins)).'[data-pinned]')
            ->assertScript(headerOrder().'.slice(0, '.count($pins).')', $pins);
        $last = $page->script(headerOrder().'.at(-1)');

        scrollToTheEnd($page)
            ->assertScript('(() => { const box = document.querySelector(`'.firstCell(end($pins)).'`).getBoundingClientRect(); return box.left >= 0 && box.left < innerWidth; })()', $areStuck)
            ->assertScript('(() => { const box = document.querySelector(`'.columnHeader($last).'`).getBoundingClientRect(); return box.left >= 0 && box.right <= innerWidth; })()', true)
            ->assertScript(isOnTop(columnHeader($last)), true);

        if ($areStuck) {
            $page->assertScript(isOnTop(firstCell(end($pins))), true);
        }
    }

    $page->assertNoJavaScriptErrors();
});

it('shows each row as two lines on a phone, headed by its name, without the pins and widths the member saved', function (): void {
    rememberCompaniesTable($this->user, ['widths' => ['updated_at' => 400], 'pinned' => ['accountOwner.name']]);
    $row = 'internal:role=list[name="companies"s] >> internal:role=listitem >> nth=0';
    $page = visitAs($this->user, "/app/{$this->workspace->slug}/companies", 390, 844)
        ->assertSeeIn($row, $this->user->name)
        ->assertNotPresent('th[data-column]')
        ->assertScript('document.documentElement.scrollWidth <= innerWidth', true);
    $name = boxOf($page, "{$row} >> internal:role=link");
    $owner = boxOf($page, "{$row} >> internal:text=\"{$this->user->name}\"s");
    $updated = boxOf($page, "{$row} >> internal:text=\"ago\"i");

    expect($owner['y'])->toBeGreaterThanOrEqual($name['y'] + $name['height'])
        ->and($owner['x'])->toBe($name['x'])
        ->and($updated['x'])->toBeGreaterThan($name['x'] + $name['width'] - 1)
        ->and($updated['width'])->toBeLessThan(100.0)
        ->and($updated['x'] + $updated['width'])->toBeLessThanOrEqual(390.0);
    $page->assertNoJavaScriptErrors();
});

it('opens the menu of a pinned column at the minimum width from a real click on its header', function (): void {
    rememberCompaniesTable($this->user, ['widths' => ['created_at' => ColumnWidth::MIN], 'pinned' => ['created_at']]);
    $page = companiesTable($this->user, $this->workspace->slug);

    expect((int) boxOf($page, columnHeader('created_at'))['width'])->toBe(ColumnWidth::MIN);
    openMenuOf($page->assertScript(isOnTop(columnTrigger('created_at')), true), 'created_at')
        ->assertNoJavaScriptErrors();
});

it('tints pinned cells like the rest of a selected row', function (): void {
    rememberCompaniesTable($this->user, ['pinned' => ['created_at']]);
    $color = fn (string $selector): string => sprintf('(() => { const canvas = document.createElement("canvas").getContext("2d"); canvas.fillStyle = getComputedStyle(document.querySelector(`%s`)).backgroundColor; canvas.fillRect(0, 0, 1, 1); return [...canvas.getImageData(0, 0, 1, 1).data].join(); })()', $selector);
    $page = companiesTable($this->user, $this->workspace->slug);
    $plain = $page->script($color(firstCell('created_at')));

    $page->click('tbody tr:first-child [role=checkbox]')
        ->hover(byRole('heading', 'Companies'))
        ->wait(0.3);
    $tinted = $page->script($color(firstCell('created_at')));

    expect($tinted)->not->toBe($plain)->toBe($page->script($color('tbody tr:first-child')));
    $page->assertNoJavaScriptErrors();
});

it('keeps the handles of scrolled headers under the pinned headers', function (): void {
    rememberCompaniesTable($this->user, ['widths' => ['accountOwner.name' => 700, 'creator.name' => 700], 'pinned' => ['created_at']]);
    $page = companiesTable($this->user, $this->workspace->slug);

    foreach (['[data-column-menu-trigger]', '[data-column-resize]'] as $control) {
        $covered = $page->script(sprintf(<<<'JS'
            (() => {
                const box = document.querySelector('[data-table-box]');
                const pinned = document.querySelector(`%s`).getBoundingClientRect();
                const control = document.querySelector(`%s %s`);
                const middle = () => { const { left, width } = control.getBoundingClientRect(); return left + width / 2; };
                box.scrollLeft += middle() - (pinned.left + pinned.width / 2);
                return document.elementFromPoint(middle(), pinned.top + pinned.height / 2)?.closest('th')?.dataset.column;
            })();
        JS, columnHeader('created_at'), columnHeader('accountOwner.name'), $control));

        expect($covered)->toBe('created_at');
    }

    $page->assertNoJavaScriptErrors();
});

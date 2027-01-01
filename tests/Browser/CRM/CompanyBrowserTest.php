<?php

declare(strict_types=1);

use App\Web\Records\Controllers\RecordPageController;
use App\Web\Records\Controllers\RecordTableViewController;

mutates(RecordPageController::class, RecordTableViewController::class);

beforeEach(function (): void {
    $this->withVite();
    $this->owner = companiesOwner();
    $this->home = "/app/{$this->owner->currentWorkspace->slug}";
});

function topbarHeading(string $heading): string
{
    return inRole('navigation', 'Topbar', byRole('heading', $heading));
}

function sidebarLink(string $name): string
{
    return inRole('navigation', 'Sidebar navigation', byRole('link', $name));
}

it('paints the import and export menu above the table toolbar', function (): void {
    openCompaniesList($this->owner)
        ->click(byRole('button', 'Import / Export'))
        ->assertVisible(byRole('menuitem', 'Export companies'))
        ->assertScript("(() => {
            const menu = [...document.querySelectorAll('[role=menu]')].find((menu) => menu.checkVisibility());
            const box = menu.getBoundingClientRect();

            return [box.left + 8, box.right - 8].every((x) => menu.contains(document.elementFromPoint(x, box.bottom - 8)));
        })()", true)
        ->assertNoJavaScriptErrors();
});

it('keeps page headings in the top bar across navigation and screen sizes', function (): void {
    seedCompanies($this->owner, ['Northwind Traders']);
    $headings = "[...document.querySelectorAll('h1')].filter((heading) => heading.checkVisibility()).map((heading) => [heading.closest('nav')?.getAttribute('aria-label'), heading.innerText.trim()].join(': '))";

    $page = visitAs($this->owner, "{$this->home}/people", 1440, 900)
        ->assertVisible(topbarHeading('People'))
        ->assertScript($headings, ['Topbar: People'])
        ->click(sidebarLink('Companies'))
        ->assertPathIs("{$this->home}/companies")
        ->assertVisible(topbarHeading('Companies'))
        ->assertScript($headings, ['Topbar: Companies'])
        ->resize(390, 844)
        ->assertVisible(topbarHeading('Companies'))
        ->assertVisible('main ul[aria-label="companies"]')
        ->assertNoJavaScriptErrors();

    $spacing = $page->script("(() => {
        const topbar = document.querySelector('nav[aria-label=Topbar]').getBoundingClientRect();
        const title = document.querySelector('nav[aria-label=Topbar] h1').getBoundingClientRect();
        const list = document.querySelector('main ul[aria-label=companies]').getBoundingClientRect();

        return {
            topbarHeight: topbar.height,
            titleInside: title.top >= topbar.top && title.bottom <= topbar.bottom,
            listStartsUnderTopbar: Math.abs(list.top - topbar.bottom) <= 1,
            hasHorizontalOverflow: document.documentElement.scrollWidth > document.documentElement.clientWidth,
        };
    })()");

    expect($spacing)->toMatchArray(['topbarHeight' => 52, 'titleInside' => true, 'listStartsUnderTopbar' => true, 'hasHorizontalOverflow' => false]);

    $page->resize(1440, 900)
        ->navigate("{$this->home}/tasks?view=all")
        ->click(byRole('button', 'All tasks, switch view'))
        ->click(byRole('menuitem', 'Board'))
        ->assertPathIs("{$this->home}/tasks/board")
        ->assertVisible(byRole('button', 'Add filter'))
        ->assertScript($headings, ['Topbar: Tasks'])
        ->click(byRole('button', 'Board, switch view'))
        ->click(byRole('menuitem', 'All tasks'))
        ->assertPathIs("{$this->home}/tasks")
        ->assertScript($headings, ['Topbar: Tasks'])
        ->resize(390, 844)
        ->click(byRole('button', 'All tasks, switch view'))
        ->click(byRole('menuitem', 'Board'))
        ->assertPathIs("{$this->home}/tasks/board")
        ->assertScript($headings, ['Topbar: Tasks'])
        ->assertNoJavaScriptErrors();
});

it('keeps the header row and its controls in place when switching between the list and the board', function (): void {
    $headerRow = "(() => {
        const row = document.querySelector('main header');
        const controls = [...row.querySelectorAll('button, input')].filter((control) => control.checkVisibility());

        return { height: row.getBoundingClientRect().height, tops: [...new Set(controls.map((control) => control.getBoundingClientRect().top))] };
    })()";

    $page = visitAs($this->owner, "{$this->home}/opportunities?view=all", 1440, 900)
        ->assertVisible(byRole('button', 'All opportunities, switch view'));

    $list = $page->script($headerRow);

    $page->click(byRole('button', 'All opportunities, switch view'))
        ->click(byRole('menuitem', 'Pipeline'))
        ->assertPathIs("{$this->home}/opportunities/board")
        ->assertVisible(byRole('button', 'Pipeline, switch view'));

    $board = $page->script($headerRow);

    expect($list['height'])->toBe(57)
        ->and($board['height'])->toBe(57)
        ->and($list['tops'])->toHaveCount(1)
        ->and($board['tops'])->toBe($list['tops']);
});

<?php

declare(strict_types=1);

use App\Models\User;
use App\Web\Frame\Presenters\PageFrame;

mutates(PageFrame::class);

beforeEach(function (): void {
    $this->withVite();

    $this->user = User::factory()->withWorkspace()->create();
    $this->home = "/app/{$this->user->currentWorkspace->slug}";
    $this->handle = byRole('separator', 'Resize sidebar');
    $this->width = '(() => Math.round(document.querySelector("#sidebar").getBoundingClientRect().width))()';
    $this->toggle = '(() => [...document.querySelectorAll("[data-sidebar-toggle]")].map((toggle) => `${toggle.closest("#sidebar") ? "sidebar" : "top bar"}: ${toggle.ariaLabel}`))()';
    $this->open = ['sidebar: Collapse sidebar'];
    $this->closed = ['top bar: Expand sidebar'];
});

it('resizes the sidebar from its edge, keeps the width across pages, and resets on double click', function (): void {
    $page = visitAs($this->user, $this->home, 1440, 900)
        ->assertScript($this->width, 288)
        ->keys($this->handle, ['ArrowRight', 'ArrowRight'])
        ->assertScript($this->width, 320)
        ->assertScript('localStorage.getItem("sidebar-width")', '320')
        ->navigate("{$this->home}/companies")
        ->assertScript($this->width, 320)
        ->drag($this->handle, byRole('button', 'User menu'))
        ->assertScript($this->width, 360);

    $page->script('void document.querySelector("[role=separator][aria-label=\"Resize sidebar\"]").dispatchEvent(new MouseEvent("dblclick", { bubbles: true }))');

    $page->assertScript($this->width, 288)
        ->assertScript('localStorage.getItem("sidebar-width")', null)
        ->assertNoJavaScriptErrors();
});

it('collapses the sidebar when dragged past half its minimum and reopens it from the rail', function (): void {
    visitAs($this->user, $this->home, 1440, 900)
        ->drag($this->handle, inRole('navigation', 'Sidebar navigation', 'svg >> nth=0'))
        ->assertScript($this->width, 48)
        ->assertScript($this->toggle, $this->closed)
        ->assertScript('localStorage.getItem("sidebar-width")', null)
        ->refresh()
        ->assertScript($this->width, 48)
        ->drag($this->handle, byRole('button', 'User menu'))
        ->assertScript($this->width, 360)
        ->assertScript($this->toggle, $this->open)
        ->assertNoJavaScriptErrors();
});

it('collapses the sidebar with an arrow key past its minimum and reopens it from the rail', function (): void {
    visitAs($this->user, $this->home, 1440, 900)
        ->assertScript($this->width, 288)
        ->keys($this->handle, ['Home'])
        ->assertScript($this->width, 220)
        ->keys($this->handle, ['ArrowLeft'])
        ->assertScript($this->toggle, $this->closed)
        ->assertScript($this->width, 48)
        ->keys($this->handle, ['ArrowRight'])
        ->assertScript($this->toggle, $this->open)
        ->assertScript($this->width, 220)
        ->assertNoJavaScriptErrors();
});

it('fits every get started step on one line in the default sidebar', function (): void {
    visitAs($this->user, $this->home, 1440, 900)
        ->assertVisible('#sidebar [data-step=import]')
        ->assertScript($this->width, 288)
        ->assertScript('[...document.querySelectorAll("#sidebar [data-step] a > span:last-child")].map((label) => Math.round(label.getBoundingClientRect().height / parseFloat(getComputedStyle(label).lineHeight))).every((lines, index, all) => all.length >= 3 && lines === 1)')
        ->assertNoJavaScriptErrors();
});

it('focuses the sidebar search field from a click on its key cap or magnifier', function (): void {
    $searchIsFocused = 'document.activeElement.matches("#sidebar input[type=search]")';

    $page = visitAs($this->user, $this->home, 1440, 900)
        ->assertScript($searchIsFocused, false)
        ->click('#sidebar [role=search] kbd')
        ->assertScript($searchIsFocused, true);

    $page->script('void document.activeElement.blur()');

    $page->assertScript($searchIsFocused, false)
        ->click('#sidebar [role=search] svg')
        ->assertScript($searchIsFocused, true)
        ->assertNoJavaScriptErrors();
});

it('keeps every navigation row 32px tall and its icon whole on the collapsed rail', function (): void {
    $rows = '(() => {
        const rows = [...document.querySelectorAll("nav[aria-label=\"Sidebar navigation\"] li a")].filter((row) => row.checkVisibility())
        const isWrong = (row) => {
            const box = row.getBoundingClientRect()
            const icon = row.querySelector("svg, img").getBoundingClientRect()

            return Math.round(box.height) !== 32 || icon.width < 16 || icon.left < box.left || icon.right > box.right
        }

        return rows.length > 4 ? rows.filter(isWrong).map((row) => row.innerText) : "too few rows"
    })()';

    visitAs($this->user, $this->home, 1440, 900)
        ->assertScript($rows, [])
        ->click('[data-sidebar-toggle]')
        ->assertScript($this->width, 48)
        ->assertScript($rows, [])
        ->assertNoJavaScriptErrors();
});

it('hands the toggle to the top bar on collapse and back on expand, keeping the navigation in place', function (): void {
    $navTop = '(() => Math.round(document.querySelector("nav[aria-label=\"Sidebar navigation\"] svg").getBoundingClientRect().top))()';

    $page = visitAs($this->user, $this->home, 1440, 900)
        ->assertScript($this->toggle, $this->open);

    $openNavTop = $page->script($navTop);

    $page->click(byRole('button', 'Collapse sidebar'))
        ->assertScript($this->width, 48)
        ->assertScript($this->toggle, $this->closed)
        ->assertVisible(inRole('navigation', 'Topbar', byRole('button', 'Expand sidebar')))
        ->assertScript($navTop, $openNavTop)
        ->hover(byRole('navigation', 'Topbar'))
        ->assertMissing('[data-slot=tooltip-content]')
        ->click(byRole('button', 'Expand sidebar'))
        ->assertScript($this->width, 288)
        ->assertScript($this->toggle, $this->open)
        ->assertScript($navTop, $openNavTop)
        ->assertNoJavaScriptErrors();
});

it('expands the collapsed rail from its button right after the pointer rested on the workspace picture', function (): void {
    $page = visitAs($this->user, $this->home, 1440, 900)
        ->click(byRole('button', 'Collapse sidebar'))
        ->assertScript($this->width, 48)
        ->hover('#sidebar >> '.byRole('button', $this->user->currentWorkspace->name))
        ->assertVisible('[data-slot=tooltip-content]')
        ->wait(0.3);

    $page->page()->locator(byRole('button', 'Expand sidebar'))->click(['force' => true]);

    $page->assertScript($this->width, 288)
        ->assertNoJavaScriptErrors();
});

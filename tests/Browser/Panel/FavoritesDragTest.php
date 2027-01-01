<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\Favorite;
use App\Models\User;
use App\Web\Favorites\Controllers\FavoriteController;
use App\Web\Favorites\Controllers\FavoriteFolderController;
use Illuminate\Support\Facades\Storage;

mutates(FavoriteController::class, FavoriteFolderController::class);
pest()->group('webkit');

beforeEach(function (): void {
    $this->withVite();
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->home = "/app/{$this->workspace->slug}";
    $this->company = fn (string $name): Company => Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => $name]);
    $this->star = fn (Company $company, int $position, ?Favorite $folder = null): Favorite => favoriteFor($this->user, $this->workspace, $company, $position, $folder);
    $this->folder = fn (int $position): Favorite => favoriteFolderFor($this->user, $this->workspace, 'Q4 renewals', $position);
});

it('drags a favorite into a folder and back out without opening the record', function (): void {
    $folder = ($this->folder)(1);
    $favorite = ($this->star)(($this->company)('Acme Corp'), 2);

    $row = 'li[data-favorite-kind=record]';
    $page = visitAs($this->user, $this->home, 1440, 900)
        ->assertVisible($row);

    $page->page()->locator($row)->dragTo($page->page()->locator('[data-favorite-folder] [role=status]'), ['steps' => 15]);

    $page->assertVisible("[data-favorite-folder] {$row}");
    waitForDatabase($page, fn (): bool => $favorite->refresh()->parent_id === $folder->getKey());

    expect($favorite->parent_id)->toBe($folder->getKey());

    $page->assertPathIs($this->home)
        ->page()->locator($row)->dragTo($page->page()->locator('li[data-favorite-kind=folder] button >> nth=0'), ['targetPosition' => ['x' => 60, 'y' => 2], 'steps' => 15]);

    $page->assertMissing("[data-favorite-folder] {$row}")
        ->assertVisible($row);
    waitForDatabase($page, fn (): bool => $favorite->refresh()->parent_id === null);

    expect($favorite->parent_id)->toBeNull();

    $page->assertPathIs($this->home)
        ->assertNoJavaScriptErrors();
});

it('moves a favorite from its row menu, past visible rows only, and into a folder', function (): void {
    $acme = ($this->star)(($this->company)('Acme Corp'), 1);
    $trashed = ($this->company)('Initech');
    $hidden = ($this->star)($trashed, 2);
    $trashed->delete();
    $globex = ($this->star)(($this->company)('Globex Inc'), 3);
    $folder = ($this->folder)(4);
    $moved = [$hidden->getKey(), $globex->getKey(), $acme->getKey(), $folder->getKey()];

    $disabled = '(() => [...document.querySelectorAll("[role=menuitem][aria-disabled=true]")].map((item) => item.innerText.trim()))()';

    $page = visitAs($this->user, $this->home, 1440, 900)
        ->hover(byRole('link', 'Acme Corp, Company'))
        ->click(byRole('button', 'Acme Corp options'))
        ->assertScript($disabled, ['Move up'])
        ->click(byRole('menuitem', 'Move down'))
        ->assertMissing('[role=menu]');

    waitForDatabase($page, fn (): bool => favoriteOrder($this->user, $this->workspace) === $moved);

    expect(favoriteOrder($this->user, $this->workspace))->toBe($moved);

    $page->hover(byRole('link', 'Acme Corp, Company'))
        ->click(byRole('button', 'Acme Corp options'))
        ->assertVisible(byRole('menuitem', 'Move up'))
        ->assertScript($disabled, [])
        ->click(byRole('menuitem', 'Move favorite to'))
        ->click(byRole('menuitem', 'Q4 renewals'))
        ->assertVisible("[data-favorite-folder] li[data-favorite=\"{$acme->getKey()}\"]");

    waitForDatabase($page, fn (): bool => $acme->refresh()->parent_id === $folder->getKey());

    expect($acme->parent_id)->toBe($folder->getKey());

    $page->assertNoJavaScriptErrors();
});

it('opens a folder menu under its button', function (): void {
    ($this->star)(($this->company)('Acme Corp'), 1, ($this->folder)(1));

    $gaps = '(() => {
        const button = document.querySelector("li[data-favorite-kind=folder] [aria-label=\"Folder options\"]").getBoundingClientRect()
        const menu = document.querySelector("[role=menu]")
        const box = menu.getBoundingClientRect()

        return [Math.abs(box.top - button.bottom) < 16, Math.abs(box.right - button.right) < 16, menu.contains(document.elementFromPoint(box.left + box.width / 2, box.top + 12))]
    })()';

    visitAs($this->user, $this->home, 1440, 900)
        ->hover('li[data-favorite-kind=folder] button >> nth=0')
        ->click(byRole('button', 'Folder options'))
        ->assertScript($gaps, [true, true, true])
        ->click(byRole('menuitem', 'Rename'))
        ->assertValue(inRole('dialog', 'Rename', byRole('textbox', 'Name')), 'Q4 renewals')
        ->assertNoJavaScriptErrors();
});

it('marks the open record active in the sidebar once it is starred', function (): void {
    $company = ($this->company)('Acme Corp');

    visitAs($this->user, "{$this->home}/companies/{$company->getKey()}", 1440, 900)
        ->click(byRole('button', 'Add to favorites'))
        ->assertAttribute(inRole('navigation', 'Sidebar navigation', byRole('link', 'Acme Corp, Company')), 'aria-current', 'page')
        ->assertNoJavaScriptErrors();
});

it('keeps the favorites list mounted while folders are created back to back', function (): void {
    $company = ($this->company)('Acme Corp');
    ($this->star)($company, 1);

    $page = visitAs($this->user, "{$this->home}/companies/{$company->getKey()}", 1440, 900)
        ->assertVisible('li[data-favorite-kind=record]');
    $page->script('void (window.firstRow = document.querySelector("li[data-favorite-kind=record]"))');

    foreach (['Q4 renewals', 'Key accounts'] as $name) {
        $page->click(byRole('button', 'New folder'))
            ->fill(inRole('dialog', 'New folder', byRole('textbox', 'Name')), $name)
            ->click(inRole('dialog', 'New folder', byRole('button', 'Create')))
            ->assertMissing('[role=dialog][data-open]')
            ->assertVisible(inRole('navigation', 'Sidebar navigation', byRole('button', $name)))
            ->assertScript('window.firstRow === document.querySelector("li[data-favorite-kind=record]")');
    }

    $page->assertNoJavaScriptErrors();
});

it('keeps a favorite logo at icon size when the sidebar collapses', function (): void {
    Storage::fake('local');

    $company = ($this->company)('Acme Corp');
    $company->addMediaFromString(onePixelPng())->usingFileName('logo.png')->toMediaCollection(Company::LOGO_MEDIA_COLLECTION, 'local');
    ($this->star)($company, 1);

    $logo = '(() => { const logo = document.querySelector("li[data-favorite-kind=record] img"); const box = logo.getBoundingClientRect(); return [logo.naturalWidth, Math.round(box.width), Math.round(box.height)]; })()';

    visitAs($this->user, $this->home, 1440, 900)
        ->assertScript($logo, [1, 16, 16])
        ->click(byRole('button', 'Collapse sidebar'))
        ->assertScript('(() => Math.round(document.querySelector("#sidebar").getBoundingClientRect().width))()', 48)
        ->assertScript($logo, [1, 16, 16])
        ->assertNoJavaScriptErrors();
});

it('fills only the open record inside a folder, across the full row', function (): void {
    $company = ($this->company)('Globex Inc');
    ($this->star)(($this->company)('Acme Corp'), 1);
    ($this->star)($company, 1, ($this->folder)(2));

    $rows = '(() => {
        const folder = document.querySelector("li[data-favorite-kind=folder] button")
        const inner = document.querySelector("[data-favorite-folder] a")
        const outer = document.querySelector("li[data-favorite-kind=record] a")
        const fill = (row) => getComputedStyle(row).backgroundColor
        const box = (element) => element.getBoundingClientRect()

        return {
            folderFill: fill(folder),
            otherFill: fill(outer),
            openIsFilled: fill(inner) !== "rgba(0, 0, 0, 0)",
            sameEdges: box(inner).left === box(folder).left && box(inner).width === box(folder).width,
            childIndented: box(inner.querySelector("svg, img")).left > box(folder.querySelector("svg")).left,
        }
    })()';

    visitAs($this->user, "{$this->home}/companies/{$company->getKey()}", 1440, 900)
        ->assertVisible('[data-favorite-folder] a[aria-current=page]')
        ->hover(byRole('button', 'User menu'))
        ->assertScript($rows, ['folderFill' => 'rgba(0, 0, 0, 0)', 'otherFill' => 'rgba(0, 0, 0, 0)', 'openIsFilled' => true, 'sameEdges' => true, 'childIndented' => true])
        ->assertNoJavaScriptErrors();
});

it('keeps the docked chat panel open and restores focus when Escape closes the favorite menu', function (): void {
    ($this->star)(($this->company)('Acme Corp'), 1);
    ($this->star)(($this->company)('Globex Inc'), 2);
    ($this->folder)(3);

    $trigger = byRole('button', 'Acme Corp options');
    $focused = '(() => document.activeElement?.innerText.trim())()';
    $menus = '(() => document.querySelectorAll("[role=menu][data-open]").length)()';

    visitAs($this->user, "{$this->home}/people", 1440, 900)
        ->click(byRole('button', 'Ask '.config()->string('chat.assistant_name')))
        ->assertVisible('[data-chat-side-panel]')
        ->assertScript('document.activeElement.closest("[data-chat-side-panel]") !== null')
        ->hover(byRole('link', 'Acme Corp, Company'))
        ->click($trigger)
        ->assertScript($menus, 1)
        ->keys('[role=menu][data-open]', 'Escape')
        ->assertMissing('[role=menu]')
        ->assertVisible('[data-chat-side-panel]')
        ->assertScript(focusedName(), 'Acme Corp options')
        ->keys($trigger, 'ArrowUp')
        ->assertScript($focused, 'Remove from favorites')
        ->keys(':focus', 'ArrowUp')
        ->assertScript($focused, 'Move favorite to')
        ->keys(':focus', 'ArrowRight')
        ->assertScript($menus, 2)
        ->assertScript($focused, 'No folder')
        ->keys(':focus', 'ArrowDown')
        ->assertScript($focused, 'Q4 renewals')
        ->keys(':focus', 'Escape')
        ->assertScript($menus, 1)
        ->assertScript($focused, 'Move favorite to')
        ->keys(':focus', 'ArrowRight')
        ->assertScript($menus, 2)
        ->assertScript($focused, 'No folder')
        ->keys(':focus', 'Tab')
        ->assertScript($menus, 0)
        ->assertVisible('[data-chat-side-panel]')
        ->assertNoJavaScriptErrors();
});

it('leaves the focus in the search field when the chat panel is ready only after the member went there', function (): void {
    $search = 'document.activeElement.matches("#sidebar [role=search] input")';

    $page = visitAs($this->user, "{$this->home}/people", 1440, 900);
    $page->script('(() => { const send = window.fetch; window.fetch = async (url, options) => { if (new URL(url, location.href).pathname.endsWith("/chat")) { await new Promise((done) => setTimeout(done, 1500)); } return send(url, options); }; })()');

    $page->click(byRole('button', 'Ask '.config()->string('chat.assistant_name')))
        ->click('#sidebar [role=search] input')
        ->assertScript($search)
        ->assertVisible('[data-chat-side-panel] [contenteditable=true]')
        ->wait(0.3)
        ->assertScript($search)
        ->assertNoJavaScriptErrors();
});

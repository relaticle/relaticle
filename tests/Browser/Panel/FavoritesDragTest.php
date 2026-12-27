<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\Favorite;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

pest()->group('webkit');

it('drags a favorite into a folder and back out without opening the record', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $folder = favoriteFolderFor($user, $workspace, 'Q4 renewals', 1);
    $company = Company::factory()->recycle([$user, $workspace])->create(['name' => 'Acme Corp']);
    $favorite = favoriteFor($user, $workspace, $company, 2);

    $row = '.fi-sidebar-favorites li[data-favorite-kind="record"]';
    $folderRow = '.fi-sidebar-favorites-folder > .fi-sidebar-item';
    $inFolder = 'document.querySelector(\'[data-favorite-folder] li[data-favorite-kind="record"]\') !== null';

    $page = visitAs($user, "/app/{$workspace->slug}", 1440, 900);
    $page->wait(0.5);
    $page->page()->locator($row)->dragTo($page->page()->locator('[data-favorite-folder-empty]'), ['steps' => 15]);

    $page->wait(1.5)->assertScript($inFolder, true)->assertPathIs("/app/{$workspace->slug}");

    expect($favorite->refresh()->parent_id)->toBe($folder->getKey());

    $page->page()->locator($row)->dragTo($page->page()->locator($folderRow), ['targetPosition' => ['x' => 60, 'y' => 2], 'steps' => 15]);

    $page->wait(1.5)->assertScript($inFolder, false)->assertPathIs("/app/{$workspace->slug}")->assertNoJavaScriptErrors();

    expect(Favorite::query()->whereKey($favorite->getKey())->value('parent_id'))->toBeNull();
});

it('moves a favorite from the shared row menu, past visible rows only, and into a folder', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $acme = favoriteFor($user, $workspace, Company::factory()->recycle([$user, $workspace])->create(['name' => 'Acme Corp']), 1);
    $trashed = Company::factory()->recycle([$user, $workspace])->create();
    $hidden = favoriteFor($user, $workspace, $trashed, 2);
    $trashed->delete();
    $globex = favoriteFor($user, $workspace, Company::factory()->recycle([$user, $workspace])->create(['name' => 'Globex Inc']), 3);
    $folder = favoriteFolderFor($user, $workspace, 'Q4 renewals', 4);

    $menu = '.fi-sidebar-favorite-menu';
    $disabled = fn (string $label): string => "[...document.querySelectorAll('{$menu} [role=menuitem]')].find((item) => item.textContent.includes('{$label}'))?.getAttribute('aria-disabled') ?? null";

    $page = visitAs($user, "/app/{$workspace->slug}", 1440, 900);
    $page->hover('[data-favorite-key="'.$acme->getKey().'"]')
        ->click('[data-favorite-key="'.$acme->getKey().'"] button[aria-haspopup=menu]')
        ->assertVisible($menu)
        ->assertScript("document.querySelectorAll('[role=menu].fi-sidebar-favorite-menu').length", 1)
        ->assertScript($disabled(__('favorites.actions.move_up')), 'true')
        ->assertScript($disabled(__('favorites.actions.move_down')), null)
        ->click("{$menu} [role=menuitem]:has-text(\"".__('favorites.actions.move_down').'")')
        ->wait(1.2)
        ->assertMissing("{$menu}:visible");

    expect(favoriteOrder($user, $workspace))->toBe([$hidden->getKey(), $globex->getKey(), $acme->getKey(), $folder->getKey()]);

    $page->hover('[data-favorite-key="'.$acme->getKey().'"]')
        ->click('[data-favorite-key="'.$acme->getKey().'"] button[aria-haspopup=menu]')
        ->assertScript($disabled(__('favorites.actions.move_up')), null)
        ->click("{$menu} button[aria-haspopup=menu]")
        ->click('.fi-sidebar-favorite-folder-picker [role=menuitem]:has-text("Q4 renewals")')
        ->wait(1.2)
        ->assertNoJavaScriptErrors();

    expect($acme->refresh()->parent_id)->toBe($folder->getKey());
});

it('opens a folder menu under its button', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $folder = favoriteFolderFor($user, $workspace, 'Q4 renewals', 1);
    favoriteFor($user, $workspace, Company::factory()->recycle([$user, $workspace])->create(), 1, $folder);

    $panelUnderButton = <<<'JS'
        (() => {
            const button = document.querySelector('.fi-sidebar-favorites-folder [aria-label="Folder options"]').getBoundingClientRect();
            const panel = [...document.querySelectorAll('.fi-dropdown-panel')].find((p) => p.textContent.includes('Rename') && getComputedStyle(p).display !== 'none');
            const box = panel.getBoundingClientRect();
            return Math.abs(box.top - button.bottom) < 16 && Math.abs(box.right - button.right) < 16 && document.elementFromPoint(box.left + box.width / 2, box.top + 12).closest('.fi-dropdown-panel') === panel;
        })()
        JS;

    $page = visitAs($user, "/app/{$workspace->slug}", 1440, 900);
    $page->hover('.fi-sidebar-favorites-folder > .fi-sidebar-item')
        ->click('.fi-sidebar-favorites-folder [aria-label="Folder options"]')
        ->wait(0.5)
        ->assertScript($panelUnderButton, true)
        ->click('Rename')
        ->assertSee(__('favorites.folders.name'))
        ->assertNoJavaScriptErrors();
});

it('marks the open record active in the sidebar once it is starred', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $company = Company::factory()->recycle([$user, $workspace])->create(['name' => 'Acme Corp']);

    $page = visitAs($user, "/app/{$workspace->slug}/companies/{$company->getKey()}", 1440, 900);
    $page->click('.fi-record-rail-actions [aria-label="Add to favorites"]')
        ->wait(1.5)
        ->assertScript('document.querySelector(\'.fi-sidebar-favorites li[data-favorite-kind="record"]\')?.classList.contains("fi-active")', true)
        ->assertNoJavaScriptErrors();
});

it('keeps the favorites list mounted while folders are created back to back', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $company = Company::factory()->recycle([$user, $workspace])->create(['name' => 'Acme Corp']);
    favoriteFor($user, $workspace, $company, 1);

    $componentId = 'document.querySelector(".fi-sidebar-favorites").closest("[wire\\\\:id]").getAttribute("wire:id")';

    $page = visitAs($user, "/app/{$workspace->slug}/companies/{$company->getKey()}", 1440, 900);
    $mounted = $page->script($componentId);

    foreach (['Q4 renewals', 'Key accounts'] as $name) {
        $page->click('.fi-sidebar-favorites-new-folder-btn')
            ->wait(0.8)
            ->type('.fi-modal-window input[type="text"]', $name)
            ->click('.fi-modal-window button[type="submit"]')
            ->wait(1.2)
            ->assertSee($name)
            ->assertScript($componentId, $mounted);
    }

    $page->assertNoJavaScriptErrors();
});

it('keeps a favorite logo at icon size when the sidebar collapses', function (): void {
    $this->withVite();
    Storage::fake('local');

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $company = Company::factory()->recycle([$user, $workspace])->create();
    $company->addMediaFromString(onePixelPng())->usingFileName('logo.png')->toMediaCollection(Company::LOGO_MEDIA_COLLECTION, 'local');
    favoriteFor($user, $workspace, $company, 1);

    $logoSize = "(() => { const box = document.querySelector('.fi-sidebar-favorites img').getBoundingClientRect(); return [Math.round(box.width), Math.round(box.height)]; })()";

    $page = visitAs($user, "/app/{$workspace->slug}", 1440, 900);
    $page->assertScript("document.querySelector('.fi-sidebar-favorites img').naturalWidth", 1);
    $page->script("Alpine.store('sidebar').close()");

    $page->assertMissing('.fi-sidebar.fi-sidebar-open')
        ->assertScript($logoSize, [16, 16])
        ->assertNoJavaScriptErrors();
});

it('fills only the open record inside a folder, across the full row', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $folder = favoriteFolderFor($user, $workspace, 'Q4 renewals', 2);
    $company = Company::factory()->recycle([$user, $workspace])->create();
    favoriteFor($user, $workspace, Company::factory()->recycle([$user, $workspace])->create(), 1);
    favoriteFor($user, $workspace, $company, 1, $folder);

    $rows = <<<'JS'
        (() => {
            const box = (selector) => document.querySelector(`.fi-sidebar-favorites ${selector}`).getBoundingClientRect();
            const fill = (selector) => getComputedStyle(document.querySelector(`.fi-sidebar-favorites ${selector}`)).backgroundColor;
            return {
                folderFill: fill('.fi-sidebar-favorites-folder .fi-sidebar-item-btn'),
                sameEdges: box('[data-favorite-folder] .fi-sidebar-item-btn').left === box('.fi-sidebar-favorites-folder .fi-sidebar-item-btn').left
                    && box('[data-favorite-folder] .fi-sidebar-item-btn').width === box('.fi-sidebar-favorites-folder .fi-sidebar-item-btn').width,
                childIndented: box('[data-favorite-folder] .fi-sidebar-item-icon').left > box('.fi-sidebar-favorites-folder .fi-sidebar-item-icon').left,
            };
        })()
        JS;

    $page = visitAs($user, "/app/{$workspace->slug}/companies/{$company->getKey()}", 1440, 900);
    $page->hover('.fi-topbar');

    expect($page->wait(0.5)->script($rows))->toBe(['folderFill' => 'rgba(0, 0, 0, 0)', 'sameEdges' => true, 'childIndented' => true]);
    $page->assertNoJavaScriptErrors();
});

it('keeps the docked chat panel open and restores focus when Escape closes the shared favorite menu', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $acme = favoriteFor($user, $workspace, Company::factory()->recycle([$user, $workspace])->create(['name' => 'Acme Corp']), 1);
    favoriteFor($user, $workspace, Company::factory()->recycle([$user, $workspace])->create(['name' => 'Globex Inc']), 2);
    favoriteFolderFor($user, $workspace, 'Q4 renewals', 3);

    $assistantName = config('chat.assistant_name');
    $trigger = "[data-favorite-key=\"{$acme->getKey()}\"] button[aria-haspopup=menu]";
    $menu = '.fi-sidebar-favorite-menu';
    $picker = '.fi-sidebar-favorite-folder-picker';

    $page = visitAs($user, "/app/{$workspace->slug}/people", 1440, 900)
        ->click("button[aria-label=\"Ask {$assistantName}\"]")
        ->assertVisible('[data-chat-side-panel]')
        ->hover("[data-favorite-key=\"{$acme->getKey()}\"]")
        ->click($trigger)
        ->assertVisible($menu)
        ->keys($menu, 'Escape')
        ->assertMissing("{$menu}:visible")
        ->assertVisible('[data-chat-side-panel]')
        ->assertScript("document.activeElement === document.querySelector('{$trigger}')", true);

    $page->keys($trigger, 'ArrowUp')
        ->assertVisible($menu)
        ->assertScript('document.activeElement?.textContent?.trim()', __('favorites.actions.remove'))
        ->keys($menu, 'ArrowUp')
        ->keys($menu, 'ArrowRight')
        ->assertVisible($picker)
        ->keys($picker, 'ArrowDown')
        ->assertScript('document.activeElement?.textContent?.trim()', 'Q4 renewals')
        ->keys($picker, 'Escape')
        ->assertMissing("{$picker}:visible")
        ->assertVisible($menu)
        ->keys($menu, 'ArrowRight')
        ->assertVisible($picker)
        ->keys($picker, 'Tab')
        ->assertMissing("{$picker}:visible")
        ->assertMissing("{$menu}:visible")
        ->assertNoJavaScriptErrors();
});

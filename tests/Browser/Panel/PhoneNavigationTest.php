<?php

declare(strict_types=1);

use App\Enums\PhoneTab;
use App\Models\Company;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Web\Frame\Presenters\PageFrame;
use Pest\Browser\Api\AwaitableWebpage;

mutates(PhoneTab::class, PageFrame::class);

const PHONE_SHEET_PLACE = '(() => { const sheets = document.querySelectorAll("[data-react-sheet][data-open]"); const box = [...sheets].at(-1)?.getBoundingClientRect(); return box && [Math.round(box.left), Math.round(innerWidth - box.right), Math.round(innerHeight - box.bottom), [...sheets].at(-1).contains(document.elementFromPoint(innerWidth / 2, innerHeight - 4))]; })()';

const AT_THE_BOTTOM_EDGE = [0, 0, 0, true];

beforeEach(function (): void {
    $this->withVite();
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->home = "/app/{$this->workspace->slug}";
    $this->markedTab = '(() => [...document.querySelectorAll("[data-slot=bottom-tabs] [aria-current=page]")].map((tab) => tab.dataset.tab))()';
});

function phoneCompaniesPage(User $user, int $width = 393, int $height = 852, int $companies = 2): AwaitableWebpage
{
    Company::factory()->count($companies)->recycle([$user, $user->currentWorkspace])->create();

    return visitAs($user, "/app/{$user->currentWorkspace->slug}/companies", $width, $height)
        ->assertVisible(phoneRow(0));
}

function phoneRow(int $index, string $inner = ''): string
{
    return inRole('list', 'companies', "li >> nth={$index}".($inner === '' ? '' : " >> {$inner}"));
}

function startSelecting(AwaitableWebpage $page): AwaitableWebpage
{
    return openPhoneTool($page, 'select')
        ->click(phoneRow(0, 'button >> nth=0'))
        ->assertChecked(phoneRow(0, '[role=checkbox]'));
}

function openBulkMore(AwaitableWebpage $page): AwaitableWebpage
{
    return startSelecting($page)
        ->click(inRole('toolbar', 'Actions for the selected records', byRole('button', 'More')))
        ->assertVisible(byRole('menuitem', 'Delete selected'));
}

it('goes from a list to its record and back to Records with the tab still marked', function (): void {
    phoneCompaniesPage($this->user)
        ->assertVisible('[data-slot=bottom-tabs]')
        ->assertScript($this->markedTab, ['records'])
        ->click(phoneRow(0, 'a'))
        ->assertPathContains("{$this->home}/companies/")
        ->assertScript($this->markedTab, ['records'])
        ->click(inRole('navigation', 'Topbar', byRole('link', 'Companies')))
        ->assertPathIs("{$this->home}/companies")
        ->click(inRole('navigation', 'Topbar', byRole('link', 'Back to Records')))
        ->assertPathIs("{$this->home}/records")
        ->assertScript($this->markedTab, ['records'])
        ->assertNoJavaScriptErrors();
});

it('keeps a workspace name of any length on one line beside the Home buttons', function (): void {
    foreach (['Halden Solar', 'Internationale Handelsgesellschaft Donaudampfschifffahrt'] as $name) {
        $this->workspace->forceFill(['name' => $name])->save();

        $page = visitAs($this->user, $this->home, 320, 568);
        $menu = boxOf($page, inRole('navigation', 'Topbar', byRole('button', $name)));
        $inbox = boxOf($page, inRole('navigation', 'Topbar', byRole('button', 'Open Inbox')));

        expect($menu['height'])->toBe(44.0)
            ->and($menu['x'] + $menu['width'])->toBeLessThanOrEqual($inbox['x']);
    }
});

it('closes the tablet drawer on Escape', function (): void {
    visitAs($this->user, "{$this->home}/companies", 768, 1024)
        ->assertAttribute('[data-drawer-toggle]', 'aria-expanded', 'false')
        ->click('[data-drawer-toggle]')
        ->assertAttribute('[data-drawer-toggle]', 'aria-expanded', 'true')
        ->assertScript('document.activeElement.closest("#sidebar nav") !== null')
        ->keys(':focus', 'Escape')
        ->assertAttribute('[data-drawer-toggle]', 'aria-expanded', 'false')
        ->assertScript('document.querySelector("#sidebar").inert')
        ->assertScript('document.activeElement.matches("[data-drawer-toggle]")')
        ->assertNoJavaScriptErrors();
});

it('closes the tablet drawer from a 44px close button in its header, which a desktop does not show', function (): void {
    $close = '#sidebar button[aria-label="Collapse sidebar"]:not([data-sidebar-toggle])';
    $reach = "(() => { const button = document.querySelector('{$close}'); const box = button.getBoundingClientRect(); return [Math.round(box.width), Math.round(box.height), button.contains(document.elementFromPoint(box.left + box.width / 2, box.top + box.height / 2))]; })()";

    $this->actingAs($this->user);
    $this->visit("{$this->home}/companies", ['viewport' => ['width' => 768, 'height' => 1024], 'hasTouch' => true, 'isMobile' => true])
        ->click('[data-drawer-toggle]')
        ->assertAttribute('[data-drawer-toggle]', 'aria-expanded', 'true')
        ->assertScript($reach, [44, 44, true])
        ->click($close)
        ->assertAttribute('[data-drawer-toggle]', 'aria-expanded', 'false')
        ->resize(1440, 900)
        ->assertVisible('[data-sidebar-toggle]')
        ->assertMissing($close)
        ->assertNoJavaScriptErrors();
});

it('keeps the drawer search reachable with the getting started checklist on a tablet', function (): void {
    $page = visitAs($this->user, "{$this->home}/companies", 768, 1024);
    $page->script('void localStorage.setItem("activation-checklist:open", "true")');

    $page->refresh()
        ->click('[data-drawer-toggle]')
        ->assertVisible('#sidebar [data-step=import]')
        ->assertScript('(() => { const search = document.querySelector("#sidebar [role=search]"); const box = search.getBoundingClientRect(); return box.left >= 0 && search.contains(document.elementFromPoint(box.x + box.width / 2, box.y + box.height / 2)); })()')
        ->assertNoJavaScriptErrors();
});

it('keeps the tab bar and the phone controls off wider screens', function (): void {
    $page = visitAs($this->user, "{$this->home}/companies", 640, 900);

    foreach ([640, 1440] as $width) {
        $page->resize($width, 900)
            ->assertVisible(byRole('button', 'New company'))
            ->assertScript('[...document.querySelectorAll("[data-slot=bottom-tabs], [data-phone-tools], [data-slot=topbar] a[href$=\"/records\"], [data-slot=topbar] button[aria-haspopup=menu]")].filter((control) => control.checkVisibility()).length', 0)
            ->click(byRole('button', 'User menu'))
            ->assertVisible('[aria-label="User menu"][data-open] a[href$="/settings/profile"]')
            ->assertMissing('[aria-label="User menu"][data-open] a[href$="/settings/all"]')
            ->keys(':focus', 'Escape')
            ->assertMissing('[aria-label="User menu"][data-open]');
    }

    $page->assertNoJavaScriptErrors();
});

it('keeps the tab bar, the rows and the sheets when a phone turns on its side', function (): void {
    phoneCompaniesPage($this->user, 852, 393)
        ->assertVisible('[data-slot=bottom-tabs]')
        ->assertMissing('[data-drawer-toggle]')
        ->click(byRole('button', 'View and filter'))
        ->assertScript(PHONE_SHEET_PLACE, AT_THE_BOTTOM_EDGE)
        ->assertNoJavaScriptErrors();
});

it('starts the next page of a list at its top', function (): void {
    phoneCompaniesPage($this->user, companies: 32)
        ->click(inRole('navigation', 'Pagination navigation', byRole('button', 'Next')))
        ->assertVisible(inRole('navigation', 'Pagination navigation', byRole('button', 'Previous')))
        ->assertScript('scrollY', 0)
        ->assertNoJavaScriptErrors();
});

it('opens the bulk bar\'s More menu as a sheet along the bottom edge of a phone', function (): void {
    openBulkMore(phoneCompaniesPage($this->user))
        ->assertScript(PHONE_SHEET_PLACE, AT_THE_BOTTOM_EDGE)
        ->assertScript('getComputedStyle(document.documentElement).overflowY', 'hidden')
        ->assertNoJavaScriptErrors();
});

it('keeps a sheet opened on a record page above the tab bar', function (): void {
    $person = People::factory()->recycle([$this->user, $this->workspace])->create();
    Task::factory()->recycle([$this->user, $this->workspace])->create()->people()->attach($person);

    visitAs($this->user, "{$this->home}/people/{$person->getKey()}", 393, 852)
        ->assertVisible('[data-slot=bottom-tabs]')
        ->click('internal:role=tab[name=/^Tasks/]')
        ->click(inRole('list', 'Tasks', 'button[aria-haspopup=menu]'))
        ->assertScript(PHONE_SHEET_PLACE, AT_THE_BOTTOM_EDGE)
        ->assertNoJavaScriptErrors();
});

it('closes the sheet on a tap outside it without opening the record underneath', function (): void {
    $page = openBulkMore(phoneCompaniesPage($this->user));
    $row = boxOf($page, phoneRow(1));

    $page->page()->locator('html')->click(['position' => ['x' => $row['x'] + 150, 'y' => $row['y'] + 30], 'force' => true]);

    $page->assertMissing('[data-react-sheet]')
        ->assertVisible(inRole('toolbar', 'Actions for the selected records', byRole('button', '1 selected. Clear selection')))
        ->assertPathIs("{$this->home}/companies")
        ->assertNoJavaScriptErrors();
});

it('docks a confirmation dialog to the bottom edge of a phone, edge to edge on a wide one', function (): void {
    openBulkMore(phoneCompaniesPage($this->user, 480))
        ->click(byRole('menuitem', 'Delete selected'))
        ->assertVisible(byRole('alertdialog', 'Delete selected Companies'))
        ->assertScript('(() => { const box = document.querySelector("[role=alertdialog]").getBoundingClientRect(); return [Math.round(box.left), Math.round(innerWidth - box.right), Math.round(innerHeight - box.bottom)]; })()', [0, 0, 0])
        ->assertNoJavaScriptErrors();
});

it('centres a notification across a phone screen', function (): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();

    visitAs($this->user, "{$this->home}/companies/{$company->getKey()}", 440, 956)
        ->click(byRole('button', 'More actions'))
        ->click(byRole('menuitem', 'Copy record ID'))
        ->assertVisible('[data-slot=toast]')
        ->assertScript('(() => { const toast = document.querySelector("[data-slot=toast]").getBoundingClientRect(); return toast.width > 300 && Math.round(toast.left) === Math.round(innerWidth - toast.right); })()')
        ->assertNoJavaScriptErrors();
});

it('ticks rows while selecting and opens them again after Cancel', function (): void {
    startSelecting(phoneCompaniesPage($this->user))
        ->assertCount(inRole('list', 'companies', '[role=checkbox][aria-checked=true]'), 1)
        ->assertPathIs("{$this->home}/companies")
        ->click(inRole('navigation', 'Topbar', byRole('button', 'Cancel')))
        ->assertCount(inRole('list', 'companies', '[role=checkbox]'), 0)
        ->click(phoneRow(0, 'a'))
        ->assertPathContains("{$this->home}/companies/")
        ->assertNoJavaScriptErrors();
});

it('steps from the tools sheet to the sort sheet and back, then closes on Escape', function (): void {
    $page = phoneCompaniesPage($this->user);

    openPhoneTool($page, 'sort')
        ->assertVisible(byRole('dialog', 'Sort by'))
        ->assertMissing(byRole('dialog', 'View and filter'))
        ->click(inRole('dialog', 'Sort by', byRole('button', 'Back')))
        ->assertVisible(byRole('dialog', 'View and filter'))
        ->assertMissing(byRole('dialog', 'Sort by'))
        ->keys(':focus', 'Escape')
        ->assertMissing('[data-react-sheet]')
        ->assertNoJavaScriptErrors();
});

it('closes a sheet that a finger drags down by its title, and holds it still under the grip of a row', function (): void {
    $drag = fn (string $from): string => <<<JS
        (() => {
            const from = document.querySelector('{$from}');
            const { x, y } = from.getBoundingClientRect();
            const at = (by) => new Touch({ identifier: 1, target: from, clientX: x + 8, clientY: y + 8 + by });
            const send = (type, touches) => from.dispatchEvent(new TouchEvent(type, { bubbles: true, cancelable: true, touches, changedTouches: touches }));

            send('touchstart', [at(0)]);
            send('touchmove', [at(20)]);
            send('touchmove', [at(400)]);

            const isMoving = from.closest('[data-react-sheet]').classList.contains('sheet-dragging');

            send('touchend', []);

            return isMoving;
        })()
        JS;

    Company::factory()->recycle([$this->user, $this->workspace])->create();

    openPhoneTool(visitAs($this->user, "{$this->home}/companies?sort=name:asc", 393, 852), 'sort')
        ->assertVisible('[data-sort-grip]')
        ->assertScript($drag('[data-sort-grip]'), false)
        ->assertVisible(byRole('dialog', 'Sort by'))
        ->assertScript($drag('[data-react-sheet][data-open] > :first-child'), true)
        ->assertMissing(byRole('dialog', 'Sort by'))
        ->assertNoJavaScriptErrors();
});

it('asks before it closes a form somebody has typed in, and keeps the text', function (): void {
    $name = inRole('dialog', 'Create Company', 'internal:role=textbox >> nth=0');
    $close = inRole('dialog', 'Create Company', byRole('button', 'Close'));

    phoneCompaniesPage($this->user)
        ->click(byRole('button', 'New company'))
        ->fill($name, 'Halden Solar')
        ->click($close)
        ->click(inRole('alertdialog', 'Discard your changes?', byRole('button', 'Keep editing')))
        ->assertMissing('[role=alertdialog]')
        ->assertValue($name, 'Halden Solar')
        ->click($close)
        ->click(inRole('alertdialog', 'Discard your changes?', byRole('button', 'Discard')))
        ->assertMissing('[role=alertdialog]')
        ->assertMissing($name)
        ->assertNoJavaScriptErrors();
});

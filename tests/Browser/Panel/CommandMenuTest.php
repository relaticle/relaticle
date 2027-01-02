<?php

declare(strict_types=1);

use App\Livewire\App\CommandMenu;
use App\Models\Company;
use App\Models\User;
use Relaticle\EmailIntegration\Models\ConnectedAccount;

pest()->group('webkit');

mutates(CommandMenu::class);

beforeEach(function (): void {
    $this->withVite();
    $this->travelTo('2026-11-13 10:00:00');

    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->ownedWorkspaces()->first();

    [$this->goodwill, $this->google] = collect(['Goodwill', 'Google'])
        ->map(fn (string $name): Company => Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => $name]))
        ->all();
});

it('opens search with the slash key and quick actions from the sidebar', function (): void {
    $page = openCompaniesPage()
        ->keys('.fi-body', '/')
        ->assertVisible(COMMAND_INPUT)
        ->assertVisible(commandRow($this->google))
        ->assertMissing(commandRow('create-task'));

    expect($page->value(COMMAND_INPUT))->toBe('');

    $page->keys(COMMAND_INPUT, 'Escape')
        ->assertMissing(COMMAND_INPUT)
        ->click('.fi-sidebar-search button')
        ->assertVisible(COMMAND_INPUT)
        ->assertVisible(commandRow('create-task'))
        ->assertMissing(commandRow($this->google))
        ->assertNoJavaScriptErrors();
});

it('opens quick actions with the command key and finds records there too', function (): void {
    openCompaniesPage()
        ->keys('.fi-body', 'Control+k')
        ->assertVisible(commandRow('create-task'))
        ->assertVisible(commandRow('help-center'))
        ->assertMissing(commandRow($this->google))
        ->fill(COMMAND_INPUT, 'invite')
        ->assertVisible(commandRow('invite'))
        ->assertMissing(commandRow('create-task'))
        ->fill(COMMAND_INPUT, 'google')
        ->assertVisible(commandRow($this->google))
        ->assertMissing(commandRow('invite'))
        ->assertNoJavaScriptErrors();
});

it('moves with the arrows, shows the highlighted record and opens it with enter', function (): void {
    openCompaniesPage()
        ->keys('.fi-body', '/')
        ->fill(COMMAND_INPUT, 'goo')
        ->assertVisible(commandRow($this->goodwill).'[aria-selected="true"]')
        ->assertSeeIn('[data-command-preview]', 'Goodwill')
        ->keys(COMMAND_INPUT, 'ArrowDown')
        ->assertVisible(commandRow($this->google).'[aria-selected="true"]')
        ->assertSeeIn('[data-command-preview]', 'Google')
        ->keys(COMMAND_INPUT, 'Enter')
        ->assertPathEndsWith("/companies/{$this->google->getKey()}")
        ->assertMissing(COMMAND_INPUT)
        ->assertNoJavaScriptErrors();
});

it('shows a clicked record, then opens it on the next click', function (): void {
    openCompaniesPage()
        ->keys('.fi-body', '/')
        ->fill(COMMAND_INPUT, 'goo')
        ->assertVisible(commandRow($this->goodwill).'[aria-selected="true"]')
        ->hover(commandRow($this->google))
        ->assertVisible(commandRow($this->goodwill).'[aria-selected="true"]')
        ->click(commandRow($this->google))
        ->assertVisible(commandRow($this->google).'[aria-selected="true"]')
        ->assertSeeIn('[data-command-preview]', 'Google')
        ->assertPathEndsWith('/companies')
        ->click(commandRow($this->google))
        ->assertPathEndsWith("/companies/{$this->google->getKey()}")
        ->assertMissing(COMMAND_INPUT)
        ->assertNoJavaScriptErrors();
});

it('opens the highlighted first record with one click', function (): void {
    openCompaniesPage()
        ->keys('.fi-body', '/')
        ->fill(COMMAND_INPUT, 'goo')
        ->assertVisible(commandRow($this->goodwill).'[aria-selected="true"]')
        ->click(commandRow($this->goodwill))
        ->assertPathEndsWith("/companies/{$this->goodwill->getKey()}");
});

it('opens a record with one click where the window has no side panel', function (): void {
    openCompaniesPage(700, 900)
        ->keys('.fi-body', '/')
        ->fill(COMMAND_INPUT, 'goo')
        ->assertVisible(commandRow($this->goodwill).'[aria-selected="true"]')
        ->assertMissing('[data-command-preview]')
        ->click(commandRow($this->google))
        ->assertPathEndsWith("/companies/{$this->google->getKey()}");
});

it('opens the record in a new tab with command and enter', function (): void {
    $page = openCompaniesPage();
    $page->script('window.open = (url) => { window.openedTab = url }');

    $page->keys('.fi-body', '/')
        ->fill(COMMAND_INPUT, 'google')
        ->assertVisible(commandRow($this->google).'[aria-selected="true"]')
        ->keys(COMMAND_INPUT, 'Meta+Enter')
        ->assertPathEndsWith('/companies');

    expect($page->script('window.openedTab'))->toEndWith("/companies/{$this->google->getKey()}");
});

it('keeps the newest results when an older search answers late', function (): void {
    $page = openCompaniesPage();
    $page->script(<<<'JS'
        (() => {
            const send = window.fetch;
            window.fetch = async (url, options) => {
                const reply = await send(url, options);
                if (String(options?.body).includes('"params":["goo"')) {
                    window.heldSearches = (window.heldSearches ?? 0) + 1;
                    await new Promise((resolve) => { window.releaseSearch = resolve });
                }
                return reply;
            };
        })()
    JS);

    $page->keys('.fi-body', '/')
        ->fill(COMMAND_INPUT, 'goo')
        ->assertScript('window.heldSearches === 1')
        ->fill(COMMAND_INPUT, 'google')
        ->assertVisible(commandRow($this->google))
        ->assertMissing(commandRow($this->goodwill));

    $page->script('window.releaseSearch()');

    $page->wait(0.5)
        ->assertVisible(commandRow($this->google))
        ->assertMissing(commandRow($this->goodwill));
});

it('shows a spinner instead of the previous record while the side panel loads slowly', function (): void {
    $page = openCompaniesPage()
        ->keys('.fi-body', '/')
        ->fill(COMMAND_INPUT, 'goo')
        ->assertSeeIn('[data-command-preview]', 'Goodwill')
        ->assertMissing('[data-command-preview-loading]');

    $page->script(<<<'JS'
        (() => {
            const send = window.fetch;
            window.fetch = async (url, options) => {
                const reply = await send(url, options);
                if (String(options?.body).includes('"method":"preview"')) {
                    await new Promise((resolve) => { window.releasePreview = resolve });
                }
                return reply;
            };
        })()
    JS);

    $page->click(commandRow($this->google))
        ->assertVisible('[data-command-preview-loading]')
        ->assertScript('document.querySelector("[data-command-preview]").innerText.trim() === "Loading…"')
        ->click(commandRow($this->goodwill).':not([aria-selected="true"])')
        ->assertMissing('[data-command-preview-loading]')
        ->assertSeeIn('[data-command-preview]', 'Goodwill')
        ->keys(COMMAND_INPUT, 'ArrowDown')
        ->assertVisible('[data-command-preview-loading]')
        ->assertScript('typeof window.releasePreview === "function"');

    $page->script('window.releasePreview()');

    $page->assertSeeIn('[data-command-preview]', 'Google')
        ->assertMissing('[data-command-preview-loading]')
        ->assertNoJavaScriptErrors();
});

it('asks for a side panel again after it failed', function (): void {
    $page = openCompaniesPage()
        ->keys('.fi-body', '/')
        ->fill(COMMAND_INPUT, 'goo')
        ->assertSeeIn('[data-command-preview]', 'Goodwill');

    $page->script('(() => { const send = window.fetch; window.fetch = async (url, options) => { if (String(options?.body).includes(\'"method":"preview"\')) { window.fetch = send; window.previewFailed = true; return new Response("", { status: 500 }) } return send(url, options) } })()');

    $page->keys(COMMAND_INPUT, 'ArrowDown')
        ->assertScript('window.previewFailed === true')
        ->keys(COMMAND_INPUT, 'ArrowUp')
        ->assertSeeIn('[data-command-preview]', 'Goodwill')
        ->keys(COMMAND_INPUT, 'ArrowDown')
        ->assertSeeIn('[data-command-preview]', 'Google');
});

it('says a search failed and offers to try again', function (): void {
    $page = openCompaniesPage()->keys('.fi-body', '/')->assertVisible(commandRow($this->google));
    $page->script('window.realFetch = window.fetch; window.fetch = async () => { throw new TypeError("Failed to fetch") }; true');

    $page->fill(COMMAND_INPUT, 'google')
        ->assertVisible('[data-command-failed]')
        ->assertMissing('[data-command-empty]')
        ->assertMissing(commandRow($this->google))
        ->assertMissing('#livewire-error');

    $page->script('window.fetch = window.realFetch');

    $page->click('[data-command-failed] button')
        ->assertVisible(commandRow($this->google))
        ->assertMissing('[data-command-failed]');
});

it('offers to reload a page that has expired, since trying again cannot work', function (): void {
    $page = openCompaniesPage()->keys('.fi-body', '/')->assertVisible(commandRow($this->google));
    $page->script('window.beforeReload = true; window.confirm = () => { window.asked = true }; window.fetch = async () => new Response("", { status: 419 }); true');

    $page->fill(COMMAND_INPUT, 'google')
        ->assertSeeIn('[data-command-failed]', 'This page has expired.')
        ->assertMissing('[data-command-empty]')
        ->assertScript('window.asked === undefined')
        ->click('[data-command-failed] button')
        ->assertScript('window.beforeReload === undefined');
});

it('keeps the keyboard after a click on the side panel', function (): void {
    openCompaniesPage()
        ->keys('.fi-body', '/')
        ->fill(COMMAND_INPUT, 'goo')
        ->assertSeeIn('[data-command-preview]', 'Goodwill')
        ->click('[data-command-preview]')
        ->keys('.fi-body', 'ArrowDown')
        ->assertVisible(commandRow($this->google).'[aria-selected="true"]')
        ->click('[data-command-preview]')
        ->keys('.fi-body', 'Escape')
        ->assertMissing(COMMAND_INPUT);
});

it('opens the first result when enter was pressed before it arrived', function (): void {
    openCompaniesPage()
        ->keys('.fi-body', '/')
        ->assertVisible(commandRow($this->google))
        ->fill(COMMAND_INPUT, 'google')
        ->keys(COMMAND_INPUT, 'Enter')
        ->assertPathEndsWith("/companies/{$this->google->getKey()}");
});

it('leaves slash, t and n alone while typing and while a dialog is open', function (): void {
    $page = openCompaniesPage();
    $page->script('document.body.append(Object.assign(document.createElement("input"), { id: "typing" }))');

    $page->click('#typing');

    foreach (['/', 't', 'n'] as $key) {
        $page->keys('#typing', $key);
    }

    $page->assertValue('#typing', '/tn')
        ->assertMissing(COMMAND_INPUT)
        ->click('.fi-header-actions-ctn button:has-text("Company")')
        ->assertVisible('.fi-modal-open .fi-modal-window');

    foreach (['/', 't', 'n', 'Control+k'] as $key) {
        $page->keys('.fi-modal-open .fi-modal-window', $key);
    }

    $page->wait(0.3)
        ->assertMissing(COMMAND_INPUT)
        ->assertPathEndsWith('/companies')
        ->assertCount('.fi-modal-open', 1);
});

it('leaves slash, t and n alone while a menu is open', function (): void {
    $page = openCompaniesPage()
        ->click('.fi-topbar .fi-user-menu-trigger')
        ->assertVisible('.fi-topbar .fi-user-menu .fi-dropdown-panel');

    foreach (['/', 't', 'n'] as $key) {
        $page->keys('.fi-body', $key);
    }

    $page->wait(0.3)
        ->assertMissing(COMMAND_INPUT)
        ->assertCount('.fi-modal-open', 0);
});

it('returns focus to where it was on escape', function (): void {
    $page = openCompaniesPage();
    $page->script('document.querySelector(".fi-sidebar-item-btn").focus()');

    $page->keys('.fi-sidebar-item-btn >> nth=0', '/')
        ->assertVisible(COMMAND_INPUT)
        ->assertScript('document.activeElement.getAttribute("role") === "combobox"')
        ->keys(COMMAND_INPUT, 'Escape')
        ->assertMissing(COMMAND_INPUT)
        ->assertScript('document.activeElement === document.querySelector(".fi-sidebar-item-btn")');
});

it('opens again right after escape', function (): void {
    $page = openCompaniesPage()
        ->keys('.fi-body', '/')
        ->assertScript('document.activeElement.getAttribute("role") === "combobox"');

    $page->script('[{ key: "Escape" }, { key: "k", ctrlKey: true }].forEach((key) => { document.activeElement.dispatchEvent(new KeyboardEvent("keydown", { ...key, bubbles: true, cancelable: true })) })');

    $page->assertVisible(commandRow('create-task'));
});

it('hands the typed text to the assistant with tab', function (): void {
    openCompaniesPage()
        ->keys('.fi-body', '/')
        ->fill(COMMAND_INPUT, 'who owns google & co?')
        ->keys(COMMAND_INPUT, 'Tab')
        ->assertPathContains('/chats')
        ->assertQueryStringHas('prompt', 'who owns google & co?');
});

it('keeps the window inside a 768 by 600 screen', function (): void {
    $page = openCompaniesPage(768, 600)
        ->keys('.fi-body', 'Control+k')
        ->assertVisible(commandRow('create-task'));

    $box = $page->script('(() => { const box = document.querySelector("[data-command-menu]").getBoundingClientRect(); return { left: box.left, top: box.top, right: innerWidth - box.right, bottom: innerHeight - box.bottom } })()');

    expect(min($box))->toBeGreaterThanOrEqual(8);

    $page->keys(COMMAND_INPUT, 'ArrowUp')
        ->assertScript('(() => { const row = document.querySelector("[data-command-row][aria-selected=true]").getBoundingClientRect(); const list = document.querySelector("[data-command-menu] [role=listbox]").parentElement.getBoundingClientRect(); return row.bottom <= list.bottom + 1 && row.top >= list.top - 1 })()');
});

it('labels a record with its type and marks a favorite', function (): void {
    favoriteFor($this->user, $this->workspace, $this->google, 1);

    openCompaniesPage()
        ->keys('.fi-body', '/')
        ->fill(COMMAND_INPUT, 'goo')
        ->assertSeeIn(commandRow($this->google).' [data-row-type]', 'Company')
        ->assertSeeIn(commandRow($this->google).' [data-row-favorite]', 'Favorite')
        ->assertVisible(commandRow($this->goodwill))
        ->assertMissing(commandRow($this->goodwill).' [data-row-favorite]');
});

it('goes to the meetings on home, and shows them without a reload when home is open', function (): void {
    ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->getKey(),
        'user_id' => $this->user->getKey(),
    ]));

    $page = openCompaniesPage(1440, 500)
        ->keys('.fi-body', 'Control+k')
        ->click(commandRow('meetings'))
        ->assertMissing(COMMAND_INPUT)
        ->assertVisible('#meetings');

    $page->script('document.querySelector("#meetings").dataset.kept = "yes"; window.scrollTo(0, 0)');

    $page->keys('.fi-body', 'Control+k')
        ->click(commandRow('meetings'))
        ->assertMissing(COMMAND_INPUT)
        ->assertVisible('#meetings[data-kept="yes"]')
        ->assertScript('document.querySelector("#meetings").getBoundingClientRect().top < window.innerHeight')
        ->assertScript('document.querySelector("#meetings").getAnimations().length > 0')
        ->assertNoJavaScriptErrors();
});

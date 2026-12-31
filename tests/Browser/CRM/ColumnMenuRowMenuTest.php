<?php

declare(strict_types=1);

use App\Enums\CrmEntity;
use App\Models\Company;
use App\Models\User;
use App\Web\Records\Controllers\RecordTableController;
use Pest\Browser\Api\AwaitableWebpage;

mutates(RecordTableController::class);

beforeEach(function (): void {
    $this->withVite();

    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->ownedWorkspaces()->first();
    Company::factory()->recycle([$this->user, $this->workspace])->count(3)->create();
    hideListColumns($this->user, $this->workspace, CrmEntity::Company, 'custom_attributes.linkedin');
});

function rowMenuOpen(): string
{
    return '(() => { const menu = document.querySelector(".fi-view-settings-row-menu"); return menu.checkVisibility() && getComputedStyle(menu).visibility === "visible"; })()';
}

function openRowMenu(AwaitableWebpage $page, string $column): AwaitableWebpage
{
    $page->click(settingsRow($column, '[data-view-settings-menu]'));

    return waitUntil($page, rowMenuOpen().' && document.activeElement.matches(".fi-view-settings-row-menu [role=menuitem]")');
}

it('closes the row menu when the list scrolls or the window resizes', function (): void {
    $page = companiesTable($this->user, $this->workspace->slug)->resize(1440, 360);
    openViewSettings($page);
    $order = $page->script(settingsOrder());

    openRowMenu($page, $order[1]);
    $page->script('document.querySelector(".fi-view-settings-scroll").scrollTop = 40');
    waitUntil($page, '!('.rowMenuOpen().')');

    openRowMenu($page, $order[1])->resize(1300, 360);
    waitUntil($page, '!('.rowMenuOpen().')')->assertNoJavaScriptErrors();
});

it('closes the row menu on Tab and Shift+Tab and returns focus to its button', function (): void {
    $page = openViewSettings(companiesTable($this->user, $this->workspace->slug));
    $trigger = settingsRow('created_at', '[data-view-settings-menu]');
    $focusedTrigger = sprintf('document.activeElement === document.querySelector(`%s`)', $trigger);

    foreach (['Tab', 'Shift+Tab'] as $key) {
        openRowMenu($page, 'created_at')->keys(':focus', $key);
        waitUntil($page, '!('.rowMenuOpen().') && '.$focusedTrigger);
    }

    $page->assertVisible('.fi-view-settings-panel')->assertNoJavaScriptErrors();
});

it('moves through the row menu with Home and End', function (): void {
    $page = openViewSettings(companiesTable($this->user, $this->workspace->slug));

    openRowMenu($page, 'created_at')->keys(':focus', 'End');
    waitUntil($page, 'document.activeElement.matches(`[data-view-settings-menu-item="remove"]`)');
    $page->keys(':focus', 'Home');
    waitUntil($page, 'document.activeElement.matches(`[data-view-settings-menu-item="label"]`)')->assertNoJavaScriptErrors();
});

it('keeps focus in the table after the label modal closes', function (): void {
    $page = openViewSettings(companiesTable($this->user, $this->workspace->slug));

    openRowMenu($page, 'created_at')->click(settingsMenuItem('label'))->assertVisible('.fi-modal-window input');
    $page->keys('.fi-modal-window input', 'Escape');

    waitUntil($page, 'document.activeElement.matches(".fi-view-settings-trigger, .fi-view-settings-trigger *")')->assertNoJavaScriptErrors();
});

it('returns focus to the column header after its label modal closes or saves', function (string $key): void {
    $page = companiesTable($this->user, $this->workspace->slug);

    $page->script(openColumnMenu('created_at'));
    waitUntil($page, menuItemFocused())->click(columnMenuItem('editLabel'))->assertVisible('.fi-modal-window input');
    $page->keys('.fi-modal-window input', $key);

    waitUntil($page, sprintf('!document.querySelector(".fi-modal-open") && document.activeElement === document.querySelector(`%s [data-column-menu-trigger]`)', columnHeader('created_at')))->assertNoJavaScriptErrors();
})->with(['Escape', 'Enter']);

it('closes the row menu when a grip is dragged', function (): void {
    $page = openViewSettings(companiesTable($this->user, $this->workspace->slug));
    $order = $page->script(settingsOrder());

    openRowMenu($page, $order[1])->drag(settingsRow($order[3], '.fi-view-settings-grip'), settingsRow($order[2], '.fi-view-settings-grip'));

    waitUntil($page, '!('.rowMenuOpen().')')->assertNoJavaScriptErrors();
});

it('keeps the row of the open menu highlighted and ties the button to the menu', function (): void {
    $page = openViewSettings(companiesTable($this->user, $this->workspace->slug));

    openRowMenu($page, 'created_at')->hover('[data-view-settings-menu-item="label"]');

    $page->assertScript(sprintf('!document.querySelector(`%s`).matches(":hover") && getComputedStyle(document.querySelector(`%s`)).backgroundColor !== "rgba(0, 0, 0, 0)"', settingsRow('created_at'), settingsRow('created_at')), true)
        ->assertScript(sprintf('document.querySelector(`%s`).getAttribute("aria-controls") === document.querySelector(".fi-view-settings-row-menu").id', settingsRow('created_at', '[data-view-settings-menu]')), true)
        ->assertNoJavaScriptErrors();
});

it('focuses the neighbouring row button after Hide from view', function (): void {
    $page = openViewSettings(companiesTable($this->user, $this->workspace->slug));
    $order = $page->script(settingsOrder());

    openRowMenu($page, $order[2])->click(settingsMenuItem('remove'));

    waitUntil($page, sprintf('document.activeElement === document.querySelector(`%s`)', settingsRow($order[3], '[data-view-settings-menu]')))->assertNoJavaScriptErrors();
});

it('opens the row menu above its button near the bottom of the viewport', function (): void {
    $page = openViewSettings(companiesTable($this->user, $this->workspace->slug)->resize(1440, 400));
    $last = $page->script(settingsOrder().'.at(-1)');

    $page->script('document.querySelectorAll(".fi-view-settings-footer").forEach((footer) => footer.remove()); document.querySelector(".fi-view-settings-scroll").scrollTop = 10000');
    openRowMenu($page, $last);

    waitUntil($page, sprintf('(() => { const menu = document.querySelector(".fi-view-settings-row-menu").getBoundingClientRect(); const button = document.querySelector(`%s`).getBoundingClientRect(); return button.bottom + 4 + menu.height > document.documentElement.clientHeight - 8 && menu.bottom <= button.top && menu.top >= 0; })()', settingsRow($last, '[data-view-settings-menu]')))
        ->assertNoJavaScriptErrors();
});

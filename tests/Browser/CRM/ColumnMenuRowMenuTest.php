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

function rowMenuButton(string $column): string
{
    return settingsRow($column, '[data-row-menu]');
}

function openRowMenus(): string
{
    return '[...document.querySelectorAll(`[role=menu][aria-label^="Options for "]`)].filter((menu) => menu.checkVisibility()).length';
}

function openRowMenu(AwaitableWebpage $page, string $column): AwaitableWebpage
{
    return $page->click(rowMenuButton($column))
        ->assertVisible(settingsMenuItem('label'))
        ->assertScript('document.activeElement.closest("[role=menu]") !== null', true);
}

it('keeps the row menu at its button when the window resizes', function (): void {
    $page = openViewSettings(companiesTable($this->user, $this->workspace->slug));

    openRowMenu($page, 'creator.name')->resize(1100, 500)->wait(0.3);
    $button = boxOf($page, rowMenuButton('creator.name'));
    $menu = boxOf($page, 'internal:role=menu[name="Options for Created By"s]');

    expect($menu['y'] - $button['y'] - $button['height'])->toBeGreaterThanOrEqual(0.0)->toBeLessThanOrEqual(8.0);
    $page->assertNoJavaScriptErrors();
});

it('closes the row menu when the list scrolls its button away', function (): void {
    $page = openViewSettings(companiesTable($this->user, $this->workspace->slug)->resize(1440, 240));

    openRowMenu($page, 'name')->script(sprintf('(() => { const list = document.querySelector(`%s`).parentElement; list.scrollTop = list.scrollHeight; })()', settingsRow('name')));

    $page->assertScript(openRowMenus(), 0)->assertNoJavaScriptErrors();
});

it('closes the row menu on Tab and Shift+Tab and keeps the focus in the list', function (): void {
    $page = openViewSettings(companiesTable($this->user, $this->workspace->slug));

    foreach (['Shift+Tab' => 'created_at', 'Tab' => 'updated_at'] as $key => $focused) {
        openRowMenu($page, 'created_at')
            ->keys(':focus', $key)
            ->assertScript(openRowMenus(), 0)
            ->assertFocused(rowMenuButton($focused));
    }

    $page->assertVisible(byRole('group', 'View settings'))->assertNoJavaScriptErrors();
});

it('moves through the row menu with Home and End', function (): void {
    $page = openViewSettings(companiesTable($this->user, $this->workspace->slug));

    openRowMenu($page, 'created_at')->keys(':focus', 'End')
        ->assertFocused(settingsMenuItem('remove'))
        ->keys(':focus', 'Home')
        ->assertFocused(settingsMenuItem('label'))
        ->assertNoJavaScriptErrors();
});

it('keeps focus in the table after the label modal closes', function (): void {
    $page = openViewSettings(companiesTable($this->user, $this->workspace->slug));

    openRowMenu($page, 'created_at')
        ->click(settingsMenuItem('label'))
        ->keys(inRole('dialog', 'Edit column label', 'internal:role=textbox'), 'Escape')
        ->assertMissing(byRole('dialog', 'Edit column label'))
        ->assertFocused(byRole('button', 'View settings'))
        ->assertNoJavaScriptErrors();
});

it('returns focus to the column header after its label modal closes or saves', function (): void {
    $page = companiesTable($this->user, $this->workspace->slug);

    foreach (['Escape', 'Enter'] as $key) {
        openMenuOf($page, 'created_at')
            ->click(columnMenuItem('editLabel'))
            ->keys(inRole('dialog', 'Edit column label', 'internal:role=textbox'), $key)
            ->assertMissing(byRole('dialog', 'Edit column label'))
            ->assertFocused(columnTrigger('created_at'));
    }

    $page->assertNoJavaScriptErrors();
});

it('closes the row menu when a grip is dragged', function (): void {
    $page = openViewSettings(companiesTable($this->user, $this->workspace->slug));

    openRowMenu($page, 'accountOwner.name')
        ->drag(settingsRow('created_at', 'button[aria-hidden=true]'), settingsRow('creator.name', 'button[aria-hidden=true]'))
        ->assertScript(openRowMenus(), 0)
        ->assertNoJavaScriptErrors();
});

it('keeps the row of the open menu highlighted and ties the button to the menu', function (): void {
    $fill = fn (string $column): string => sprintf('getComputedStyle(document.querySelector(`%s`)).backgroundColor', settingsRow($column));
    $page = openViewSettings(companiesTable($this->user, $this->workspace->slug));

    openRowMenu($page, 'created_at')
        ->hover(settingsMenuItem('label'))
        ->assertScript(sprintf('!document.querySelector(`%s`).matches(":hover") && %s !== %s', settingsRow('created_at'), $fill('created_at'), $fill('name')), true)
        ->assertAttribute(rowMenuButton('created_at'), 'aria-expanded', 'true')
        ->assertScript(sprintf('document.getElementById(document.querySelector(`%s`).getAttribute("aria-controls"))?.getAttribute("role")', rowMenuButton('created_at')), 'menu')
        ->assertNoJavaScriptErrors();
});

it('focuses the neighbouring row button after Hide from view', function (): void {
    $page = openViewSettings(companiesTable($this->user, $this->workspace->slug));

    openRowMenu($page, 'creator.name')
        ->click(settingsMenuItem('remove'))
        ->assertMissing(settingsRow('creator.name'))
        ->assertFocused(rowMenuButton('created_at'))
        ->assertNoJavaScriptErrors();
});

it('opens the row menu above its button near the bottom of the viewport', function (): void {
    $page = openViewSettings(companiesTable($this->user, $this->workspace->slug)->resize(1440, 380));
    $last = $page->script(settingsOrder().'.at(-1)');

    openRowMenu($page, $last)->wait(0.3);
    $button = boxOf($page, rowMenuButton($last));
    $menu = boxOf($page, 'internal:role=menu[name=/^Options for /]');

    expect($button['y'] + $button['height'] + $menu['height'])->toBeGreaterThan(380.0 - 16.0)
        ->and($menu['y'] + $menu['height'])->toBeLessThanOrEqual($button['y'])
        ->and($menu['y'])->toBeGreaterThanOrEqual(0.0);
    $page->assertNoJavaScriptErrors();
});

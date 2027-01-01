<?php

declare(strict_types=1);

use App\Web\Records\Controllers\RecordAttributeController;
use App\Web\Records\Controllers\RecordTableController;
use Pest\Browser\Api\AwaitableWebpage;

mutates(RecordTableController::class, RecordAttributeController::class);

beforeEach(function (): void {
    $this->travelTo('2026-11-13 10:00:00');
    $this->owner = companiesOwner();
    $this->slug = $this->owner->currentWorkspace->slug;
    seedCompanies($this->owner, ['Acme Robotics', 'Globex', 'Initech']);
});

function openPhoneViewSettings(object $test): AwaitableWebpage
{
    return openViewSettings(openOn($test->owner, $test->owner->currentWorkspace, 'companies', 390, 844)->wait(0.3));
}

function settingsButton(string $name): string
{
    return inRole('group', 'View settings', byRole('button', $name));
}

function rowMenuItems(string $row): string
{
    return "(() => [...document.querySelectorAll('[role=menu]')].filter((menu) => menu.checkVisibility() && menu.getAttribute('aria-label') === ".json_encode("Options for {$row}").").flatMap((menu) => [...menu.querySelectorAll('[role=menuitem]')]).filter((item) => item.checkVisibility()).map((item) => item.innerText.trim()))()";
}

it('keeps the view settings order in step with the headers', function (): void {
    $page = companiesTable($this->owner, $this->slug);
    $order = $page->script(headerOrder());
    $at = array_search('created_at', $order, true);
    [$order[$at - 1], $order[$at]] = [$order[$at], $order[$at - 1]];

    $page->script(openColumnMenu('created_at'));
    $page->click(columnMenuItem('moveLeft'))
        ->assertScript(headerOrder(), $order);

    openViewSettings($page)
        ->assertScript(settingsOrder(), $order)
        ->assertNoJavaScriptErrors();
});

it('hides a column from view settings and shows it again from the add attribute panel, in rows of one height', function (): void {
    $page = openViewSettings(companiesTable($this->owner, $this->slug))->wait(0.3);
    $row = boxOf($page, settingsRow('accountOwner.name'));

    removeFromSettings($page, 'accountOwner.name')
        ->assertMissing(columnHeader('accountOwner.name'))
        ->assertMissing(settingsRow('accountOwner.name'))
        ->assertVisible(byRole('group', 'View settings'))
        ->click(settingsButton('Add attribute to view'))
        ->assertVisible(settingsButton('Show Account Owner'));

    expect(round(boxOf($page, settingsButton('Show Account Owner'))['height']))->toBe(round($row['height']));

    $page->click(settingsButton('Show Account Owner'))
        ->assertVisible(columnHeader('accountOwner.name'))
        ->assertScript(headerOrder().'.at(-1)', 'accountOwner.name')
        ->click(settingsButton('Back'))
        ->assertScript(settingsOrder().'.at(-1)', 'accountOwner.name')
        ->assertNoJavaScriptErrors();
});

it('reorders a column by dragging it in view settings and keeps the order after a reload', function (): void {
    $page = openViewSettings(companiesTable($this->owner, $this->slug));
    $order = $page->script(headerOrder());
    [$moved, $target] = [$order[3], $order[1]];
    $expected = [$order[0], $moved, $target, $order[2], ...array_slice($order, 4)];

    $page->drag(settingsRow($moved, 'button[aria-hidden=true]'), settingsRow($target, 'button[aria-hidden=true]'))
        ->assertScript(headerOrder(), $expected)
        ->assertScript(settingsOrder(), $expected)
        ->assertScript('document.querySelector("table").closest("[aria-busy=true]") === null', true)
        ->refresh()
        ->assertPresent(columnHeader('created_at'))
        ->assertScript(headerOrder(), $expected)
        ->assertNoJavaScriptErrors();
});

it('reaches every row menu from the keyboard and returns focus to the trigger on Escape', function (): void {
    $trigger = byRole('button', 'View settings');
    $page = companiesTable($this->owner, $this->slug)
        ->keys($trigger, 'Enter')
        ->assertVisible(byRole('group', 'View settings'))
        ->assertScript(focusedName(), 'Options for Company');

    $labels = $page->script('[...document.querySelectorAll(`[role=group][aria-label="View settings"] [data-row-menu]`)].map((button) => button.getAttribute("aria-label"))');
    expect(count($labels))->toBeGreaterThan(3);

    foreach ([...array_slice($labels, 1), 'Add attribute to view'] as $name) {
        $page->keys(':focus', 'Tab')->assertScript(focusedName(), $name);
    }

    $page->keys(settingsRow('created_at', '[data-row-menu]'), 'Enter')
        ->assertScript(focusedName(), 'Edit column label')
        ->keys(settingsMenuItem('label'), 'ArrowDown')
        ->assertScript(focusedName(), 'Hide from view')
        ->keys(settingsMenuItem('remove'), 'Escape')
        ->assertFocused(settingsRow('created_at', '[data-row-menu]'))
        ->assertMissing(settingsMenuItem('remove'))
        ->assertVisible(byRole('group', 'View settings'))
        ->assertPresent(columnHeader('created_at'))
        ->keys(settingsRow('created_at', '[data-row-menu]'), 'Enter')
        ->assertScript(focusedName(), 'Edit column label')
        ->keys(settingsMenuItem('label'), 'ArrowDown')
        ->keys(settingsMenuItem('remove'), 'Enter')
        ->assertMissing(columnHeader('created_at'))
        ->keys(':focus', 'Escape')
        ->assertMissing(byRole('group', 'View settings'))
        ->assertFocused($trigger)
        ->assertNoJavaScriptErrors();
});

it('focuses the first row when view settings opens from the keyboard, steps with the arrow keys and clears the add panel search with Escape', function (): void {
    $add = settingsButton('Add attribute to view');
    $search = byPlaceholder('Search company attributes…');

    companiesTable($this->owner, $this->slug)
        ->keys(byRole('button', 'View settings'), 'Enter')
        ->assertFocused(settingsRow('name', '[data-row-menu]'))
        ->keys(':focus', 'ArrowDown')
        ->assertFocused('[role=group][aria-label="View settings"] :nth-child(2 of [data-drag-key]) [data-row-menu]')
        ->keys(':focus', 'ArrowUp')
        ->assertFocused(settingsRow('name', '[data-row-menu]'))
        ->keys(':focus', 'ArrowUp')
        ->assertFocused($add)
        ->keys($add, 'Enter')
        ->assertFocused($search)
        ->type($search, 'zzz')
        ->keys($search, 'Escape')
        ->assertFocused($add)
        ->keys($add, 'Enter')
        ->assertValue($search, '')
        ->keys($search, 'Escape')
        ->assertFocused($add)
        ->keys($add, 'Escape')
        ->assertMissing($add)
        ->assertFocused(byRole('button', 'View settings'))
        ->assertNoJavaScriptErrors();
});

it('opens the row menu beside its button, aligned to its start edge and inside the viewport', function (): void {
    $trigger = settingsRow('created_at', '[data-row-menu]');
    $menu = byRole('menu', 'Options for Creation Date');

    $page = openViewSettings(companiesTable($this->owner, $this->slug))
        ->click(settingsRow('name', '[data-row-menu]'))
        ->assertScript(rowMenuItems('Company'), ['Edit column label'])
        ->click($trigger)
        ->assertScript(rowMenuItems('Creation Date'), ['Edit column label', 'Hide from view'])
        ->assertAttribute($trigger, 'aria-expanded', 'true')
        ->wait(0.3);

    $button = boxOf($page, $trigger);
    $box = boxOf($page, $menu);

    expect(abs($box['x'] - $button['x']))->toBeLessThanOrEqual(1.0)
        ->and($box['y'])->toBeGreaterThanOrEqual($button['y'] + $button['height'])
        ->and($box['x'] + $box['width'])->toBeLessThanOrEqual(1440.0)
        ->and($box['y'] + $box['height'])->toBeLessThanOrEqual(900.0);
    $page->assertNoJavaScriptErrors();
});

it('changes a column label from its row menu and shows it in the row and the header', function (): void {
    $page = openViewSettings(companiesTable($this->owner, $this->slug))
        ->click(settingsRow('created_at', '[data-row-menu]'))
        ->click(settingsMenuItem('label'))
        ->type('[role=dialog] input', 'Added on')
        ->click('internal:role=dialog >> '.byRole('button', 'Save'))
        ->assertMissing('[role=dialog] input')
        ->assertSeeIn(columnHeader('created_at'), 'Added on');

    openViewSettings($page)
        ->assertSeeIn(settingsRow('created_at'), 'Added on')
        ->assertNoJavaScriptErrors();
});

it('creates an attribute from the add panel and shows it as a column, with focus back on view settings', function (): void {
    $dialog = byRole('dialog', 'Create new attribute');

    $page = removeFromSettings(openViewSettings(companiesTable($this->owner, $this->slug)), 'created_at')
        ->assertMissing(columnHeader('created_at'))
        ->click(settingsButton('Add attribute to view'))
        ->click(settingsButton('Create new attribute'))
        ->type("{$dialog} >> internal:role=textbox >> nth=0", 'Lead score')
        ->click("{$dialog} >> internal:role=combobox")
        ->assertScript('[...document.querySelectorAll("[role=option]")].filter((option) => option.checkVisibility() && option.querySelector("svg")).length > 10', true)
        ->click(byRole('option', 'Select'))
        ->assertVisible("{$dialog} >> ".byPlaceholder('Option name'))
        ->click("{$dialog} >> internal:role=combobox")
        ->click(byRole('option', 'Number'))
        ->assertMissing("{$dialog} >> ".byPlaceholder('Option name'))
        ->click("{$dialog} >> ".byRole('button', 'Create attribute'))
        ->assertMissing($dialog)
        ->assertPresent(columnHeader('custom_attributes.lead_score'))
        ->assertScript(headerOrder().'.at(-1)', 'custom_attributes.lead_score')
        ->assertFocused(byRole('button', 'View settings'));

    openViewSettings($page)
        ->assertScript(settingsOrder().'.at(-1)', 'custom_attributes.lead_score')
        ->assertNoJavaScriptErrors();
});

it('puts a created attribute last in a table the member never changed', function (): void {
    $dialog = byRole('dialog', 'Create new attribute');

    openViewSettings(companiesTable($this->owner, $this->slug))
        ->click(settingsButton('Add attribute to view'))
        ->click(settingsButton('Create new attribute'))
        ->type("{$dialog} >> internal:role=textbox >> nth=0", 'Lead score')
        ->click("{$dialog} >> ".byRole('button', 'Create attribute'))
        ->assertMissing($dialog)
        ->assertPresent(columnHeader('custom_attributes.lead_score'))
        ->assertScript(headerOrder().'.at(-1)', 'custom_attributes.lead_score')
        ->assertNoJavaScriptErrors();
});

it('opens view settings as a sheet on a phone without overflowing the header and shows every row menu button', function (): void {
    $page = openPhoneViewSettings($this)
        ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth', true)
        ->assertScript('(() => { const buttons = [...document.querySelectorAll(`[role=group][aria-label="View settings"] [data-row-menu]`)]; return buttons.length > 1 && buttons.every((button) => button.checkVisibility({ opacityProperty: true }) && Number(getComputedStyle(button).opacity) > 0); })()', true);

    $sheet = boxOf($page, byRole('group', 'View settings'));
    $tools = boxOf($page, 'internal:role=button[name="View and filter"s][include-hidden=true]');

    expect([round($sheet['x']), round($sheet['width']), round($sheet['y'] + $sheet['height'])])->toBe([0.0, 390.0, 844.0])
        ->and($tools['x'] + $tools['width'])->toBeLessThanOrEqual(390.0);
    $page->assertNoJavaScriptErrors();
});

it('opens the attribute type list as a sheet on a phone', function (): void {
    $page = openPhoneViewSettings($this)
        ->click(settingsButton('Add attribute to view'))
        ->click(settingsButton('Create new attribute'))
        ->click(byRole('dialog', 'Create new attribute').' >> internal:role=combobox')
        ->assertVisible(byRole('option', 'Text'))
        ->wait(0.5);

    expect($page->script('(() => { const box = [...document.querySelectorAll("[role=option]")].find((option) => option.checkVisibility()).closest("[data-react-sheet]").getBoundingClientRect(); return [Math.round(box.left), Math.round(box.right), Math.round(box.bottom)]; })()'))->toBe([0, 390, 844]);
    $page->assertNoJavaScriptErrors();
});

it('shows the row menu button without a hover and darkens it and fills the row on hover', function (): void {
    $look = sprintf('(() => { const row = document.querySelector(`%s`); const button = row.querySelector("[data-row-menu]"); return [getComputedStyle(row).backgroundColor, getComputedStyle(button).color, button.checkVisibility({ opacityProperty: true })]; })()', settingsRow('created_at'));

    $page = openViewSettings(companiesTable($this->owner, $this->slug))->wait(0.3);
    $rest = $page->script($look);
    $page->hover(settingsRow('created_at'))->wait(0.3);
    $hover = $page->script($look);

    expect($rest[2])->toBeTrue()
        ->and($hover[0])->not->toBe($rest[0])
        ->and($hover[1])->not->toBe($rest[1]);
    $page->assertNoJavaScriptErrors();
});

it('never starts a drag from the row menu button', function (): void {
    $page = openViewSettings(companiesTable($this->owner, $this->slug));
    $order = $page->script(settingsOrder());

    $page->drag(settingsRow($order[3], '[data-row-menu]'), settingsRow($order[1], 'button[aria-hidden=true]'))
        ->wait(1)
        ->assertScript(settingsOrder(), $order)
        ->assertScript(headerOrder(), $order)
        ->assertNoJavaScriptErrors();
});

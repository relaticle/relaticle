<?php

declare(strict_types=1);

use App\Models\People;
use App\Support\CurrentWorkspace;
use App\Web\Records\Controllers\RecordValueController;
use Pest\Browser\Api\AwaitableWebpage;

mutates(RecordValueController::class);

pest()->group('webkit');

const JOB_TITLE = 'td[data-column="custom_attributes.job_title"]';

const MARKED_VALUES = "[...document.querySelectorAll('[data-value-menu-active]')].map((marked) => [marked.dataset.column, getComputedStyle(marked).outlineStyle, getComputedStyle(marked).outlineWidth].join(' '))";

beforeEach(function (): void {
    $this->withVite();
    $this->owner = companiesOwner();
    $this->workspace = $this->owner->currentWorkspace;
    $this->actingAs($this->owner);
    $this->person = People::factory()->recycle([$this->owner, $this->workspace])->create(['name' => 'Nora Reyes']);

    foreach (['2026-12-18 17:46:00' => 'Founder', '2026-12-19 01:23:00' => 'Advisor'] as $at => $title) {
        $this->travelTo($at);
        resolve(CurrentWorkspace::class)->within($this->workspace, fn () => $this->person->saveCustomAttributes(['job_title' => $title]));
    }
});

it('opens the value menu on right-click, shows the edit history and closes both on Escape', function (): void {
    $menu = byRole('menuitem', 'View edit history');
    $history = byRole('dialog', 'Edit history');
    $marked = ['custom_attributes.job_title solid 2px'];

    visitAs($this->owner, "/app/{$this->workspace->slug}/people", 1440, 900)
        ->rightClick(JOB_TITLE)
        ->assertVisible($menu)
        ->assertScript(MARKED_VALUES, $marked)
        ->click($menu)
        ->assertMissing($menu)
        ->assertSeeIn($history, 'Avery Owner')
        ->assertSeeIn($history, '19 Dec 2026 1:23 AM')
        ->assertScript("[...document.querySelectorAll('[role=dialog] li')].map((change) => change.innerText.trim().split('\\n').pop().trim())", ['Updated: Advisor', 'Updated: Founder'])
        ->assertScript(MARKED_VALUES, $marked)
        ->keys($history, 'Escape')
        ->assertMissing($history)
        ->assertScript(MARKED_VALUES, [])
        ->rightClick(JOB_TITLE)
        ->keys($menu, 'Escape')
        ->assertMissing($menu)
        ->assertScript(MARKED_VALUES, [])
        ->assertNoJavaScriptErrors();
});

function askForTheValueMenuFromTheKeyboard(AwaitableWebpage $page): AwaitableWebpage
{
    $page->page()->locator(JOB_TITLE.' a')->focus();
    $page->script("document.activeElement.dispatchEvent(new MouseEvent('contextmenu', { bubbles: true, cancelable: true, clientX: 0, clientY: 0 }))");

    return $page->assertVisible('[role=menu]')->assertScript("document.activeElement.closest('[role=menu]') !== null", true);
}

function valueMenuIsUnderItsValue(): string
{
    return "(() => { const cell = document.querySelector('".JOB_TITLE."').getBoundingClientRect(); const menu = document.querySelector('[role=menu]').getBoundingClientRect(); return Math.abs(menu.left - Math.min(cell.left, innerWidth - menu.width - 8)) <= 1 && Math.abs(menu.top - cell.bottom) <= 1; })()";
}

it('works the value menu from the keyboard', function (): void {
    $focusIsBack = "document.activeElement === document.querySelector('".JOB_TITLE." a')";
    $page = visitAs($this->owner, "/app/{$this->workspace->slug}/people", 1680, 900)->assertSeeIn(JOB_TITLE, 'Advisor');

    askForTheValueMenuFromTheKeyboard($page)
        ->assertScript(valueMenuIsUnderItsValue(), true)
        ->keys(':focus', 'Home')
        ->assertScript(focusedName(), 'Copy')
        ->keys(':focus', 'ArrowDown')
        ->assertScript(focusedName(), 'Paste')
        ->keys(':focus', 'ArrowDown')
        ->assertScript(focusedName(), 'View edit history')
        ->keys(':focus', ['ArrowUp', 'ArrowUp', 'ArrowUp'])
        ->assertScript(focusedName(), 'Clear value')
        ->keys(':focus', ['ArrowUp', 'Enter'])
        ->assertSeeIn(byRole('dialog', 'Edit history'), 'Advisor')
        ->keys(byRole('dialog', 'Edit history'), 'Escape')
        ->assertMissing(byRole('dialog', 'Edit history'))
        ->assertScript($focusIsBack, true);

    askForTheValueMenuFromTheKeyboard($page)
        ->keys(':focus', 'Tab')
        ->assertMissing('[role=menu]')
        ->assertScript($focusIsBack, true)
        ->assertNoJavaScriptErrors();
});

it('starts on the first entry of a value menu that the keyboard opens', function (): void {
    $page = visitAs($this->owner, "/app/{$this->workspace->slug}/people", 1440, 900)->assertSeeIn(JOB_TITLE, 'Advisor');

    askForTheValueMenuFromTheKeyboard($page)->assertScript(focusedName(), 'Copy');
});

it('keeps the value menu of the keyboard under its value at the right edge of the window', function (): void {
    $page = visitAs($this->owner, "/app/{$this->workspace->slug}/people", 1440, 900)->assertSeeIn(JOB_TITLE, 'Advisor');

    askForTheValueMenuFromTheKeyboard($page)->assertScript(valueMenuIsUnderItsValue(), true);
});

it('opens the value menu on a long press in the details of a record on a phone and takes the next tap', function (): void {
    $touch = fn (string $type): string => "(() => { const value = [...document.querySelectorAll('[role=dialog] dd')].find((value) => value.innerText.trim() === 'Advisor').firstElementChild; const box = value.getBoundingClientRect(); value.dispatchEvent(new PointerEvent('{$type}', { bubbles: true, pointerType: 'touch', clientX: box.left + 4, clientY: box.top + 4 })); })()";

    $page = visitAs($this->owner, "/app/{$this->workspace->slug}/people/{$this->person->getKey()}", 390, 844)
        ->click(byRole('button', 'See and edit all details'))
        ->assertSeeIn(byRole('dialog', 'Details'), 'Advisor')
        ->wait(0.5);

    $page->script($touch('pointerdown'));
    $page->assertVisible('[role=menu]')
        ->assertScript("(() => { const menu = document.querySelector('[role=menu]').getBoundingClientRect(); return menu.left >= 0 && menu.right <= innerWidth && menu.bottom <= innerHeight; })()", true);
    $page->script($touch('pointerup'));

    $page->wait(0.5)
        ->click(byRole('menuitem', 'View edit history'))
        ->assertSeeIn(byRole('dialog', 'Edit history'), 'Advisor')
        ->keys(byRole('dialog', 'Edit history'), 'Escape')
        ->assertMissing(byRole('dialog', 'Edit history'))
        ->assertVisible(byRole('dialog', 'Details'))
        ->assertNoJavaScriptErrors();
});

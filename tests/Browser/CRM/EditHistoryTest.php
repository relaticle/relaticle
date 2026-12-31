<?php

declare(strict_types=1);

use App\Models\People;
use App\Models\User;
use App\Web\Records\Controllers\RecordValueController;
use Relaticle\CustomAttributes\Services\TenantContextService;

mutates(RecordValueController::class);

pest()->group('webkit');

const JOB_TITLE_VALUE = '[class~="fi-ta-cell-custom-attributes.job-title"] [data-value-menu]';

const ACTIVE_OUTLINE = "(() => { const active = document.querySelectorAll('[data-value-menu-active]'); return active.length === 1 ? [active[0].matches('.fi-ta-cell'), getComputedStyle(active[0]).outlineStyle, getComputedStyle(active[0]).outlineWidth] : active.length; })()";

const FOCUSED_ITEM = 'document.activeElement?.dataset?.valueMenuItem ?? document.activeElement?.tagName';

beforeEach(function (): void {
    $this->withVite();

    $this->user = User::factory()->withWorkspace()->create(['name' => 'Manuk Minasyan']);
    $this->workspace = $this->user->ownedWorkspaces()->first();
    $this->actingAs($this->user);
    TenantContextService::setTenantId($this->workspace->getKey());

    $person = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Nora Reyes']);
    $this->travelTo('2026-12-18 17:46:00');
    $person->saveCustomAttributes(['job_title' => 'Founder']);
    $this->travelTo('2026-12-19 01:23:00');
    $person->saveCustomAttributes(['job_title' => 'Advisor']);
    $this->travelBack();
});

it('opens the value menu on right-click, shows the edit history and closes both on Escape', function (): void {
    $page = visitAs($this->user, "/app/{$this->workspace->slug}/people", 1440, 900);

    $page->rightClick(JOB_TITLE_VALUE)->assertVisible('.fi-value-menu');
    expect($page->script(ACTIVE_OUTLINE))->toBe([true, 'solid', '2px']);

    $page->click('[data-value-menu-item="history"]')
        ->wait(1)
        ->assertMissing('.fi-value-menu')
        ->assertVisible('.fi-value-history')
        ->assertSeeIn('.fi-value-history', 'Edit history')
        ->assertSeeIn('.fi-value-history', 'Manuk Minasyan')
        ->assertSeeIn('.fi-value-history', '19 Dec 2026 1:23 AM')
        ->assertSeeIn('.fi-value-history', 'Advisor');

    expect($page->script("[...document.querySelectorAll('[data-value-history-value]')].map((value) => value.innerText.trim())"))
        ->toBe(['Updated: Advisor', 'Updated: Founder'])
        ->and($page->script(ACTIVE_OUTLINE))->toBe([true, 'solid', '2px']);

    $page->keys('.fi-value-history', 'Escape')->assertMissing('.fi-value-history');
    expect($page->script(ACTIVE_OUTLINE))->toBe(0);

    $page->rightClick(JOB_TITLE_VALUE)->assertVisible('.fi-value-menu');
    $page->keys('.fi-value-menu', 'Escape')->assertMissing('.fi-value-menu');
    expect($page->script(ACTIVE_OUTLINE))->toBe(0);
    $page->assertNoJavaScriptErrors();
});

it('works the value menu from the keyboard', function (): void {
    $page = visitAs($this->user, "/app/{$this->workspace->slug}/people", 1440, 900);

    $opened = $page->script(<<<'JS'
        (() => {
            const value = document.querySelector('[class~="fi-ta-cell-custom-attributes.job-title"] [data-value-menu]');
            value.closest('.fi-ta-cell').setAttribute('tabindex', '-1');
            value.closest('.fi-ta-cell').focus();
            value.dispatchEvent(new MouseEvent('contextmenu', { bubbles: true, cancelable: true, clientX: 0, clientY: 0 }));

            return true;
        })()
        JS);
    $page->wait(0.3)->assertVisible('.fi-value-menu');

    expect($opened)->toBeTrue()
        ->and($page->script(<<<'JS'
            (() => {
                const cell = document.querySelector('[class~="fi-ta-cell-custom-attributes.job-title"]').getBoundingClientRect();
                const menu = document.querySelector('.fi-value-menu').getBoundingClientRect();

                return Math.abs(menu.left - Math.min(cell.left, window.innerWidth - menu.width - 8)) <= 1 && Math.abs(menu.top - cell.bottom) <= 1;
            })()
            JS))->toBeTrue()
        ->and($page->script(FOCUSED_ITEM))->toBe('copy');

    $page->keys('.fi-value-menu', 'ArrowDown');
    expect($page->script(FOCUSED_ITEM))->toBe('paste');
    $page->keys('.fi-value-menu', 'ArrowDown');
    expect($page->script(FOCUSED_ITEM))->toBe('history');
    $page->keys('.fi-value-menu', 'ArrowUp');
    $page->keys('.fi-value-menu', 'ArrowUp');
    $page->keys('.fi-value-menu', 'ArrowUp');
    expect($page->script(FOCUSED_ITEM))->toBe('clear');
    $page->keys('.fi-value-menu', 'ArrowUp');

    $page->keys('.fi-value-menu', 'Enter')->wait(1)->assertVisible('.fi-value-history')->assertSeeIn('.fi-value-history', 'Advisor');

    $page->keys('.fi-value-history', 'Escape')->assertMissing('.fi-value-history');
    expect($page->script("document.activeElement === document.querySelector('[class~=\"fi-ta-cell-custom-attributes.job-title\"]')"))->toBeTrue();

    $page->script("document.querySelector('[class~=\"fi-ta-cell-custom-attributes.job-title\"] [data-value-menu]').dispatchEvent(new MouseEvent('contextmenu', { bubbles: true, cancelable: true, clientX: 0, clientY: 0 }))");
    $page->wait(0.3)->assertVisible('.fi-value-menu');
    $page->keys('.fi-value-menu', 'Tab')->assertMissing('.fi-value-menu');
    expect($page->script("document.activeElement === document.querySelector('[class~=\"fi-ta-cell-custom-attributes.job-title\"]')"))->toBeTrue();
    $page->assertNoJavaScriptErrors();
});

it('clears a value from the menu and shows the change in the table', function (): void {
    $page = visitAs($this->user, "/app/{$this->workspace->slug}/people", 1440, 900);

    $page->assertSeeIn(JOB_TITLE_VALUE, 'Advisor')
        ->rightClick(JOB_TITLE_VALUE)
        ->click('[data-value-menu-item="clear"]')
        ->wait(1.5)
        ->assertDontSeeIn('[class~="fi-ta-cell-custom-attributes.job-title"]', 'Advisor')
        ->assertNoJavaScriptErrors();
});

it('opens the value menu on a long press in the details of a record on a phone and takes the next tap', function (): void {
    $person = People::query()->withoutGlobalScopes()->where('name', 'Nora Reyes')->sole();
    $page = visitAs($this->user, "/app/{$this->workspace->slug}/people/{$person->getKey()}", 390, 844)
        ->click('.fi-phone-details-link')
        ->assertVisible('.fi-record-details-sheet[data-open]')
        ->wait(0.5);

    $page->script(<<<'JS'
        (() => {
            const value = [...document.querySelectorAll('.fi-record-details-sheet [data-value-menu]')].find((element) => element.innerText.includes('Advisor'));
            const box = value.getBoundingClientRect();
            return value.dispatchEvent(new PointerEvent('pointerdown', { bubbles: true, pointerType: 'touch', clientX: box.left + 4, clientY: box.top + 4 }));
        })()
        JS);

    $page->wait(0.8)->assertVisible('.fi-value-menu');

    expect($page->script("(() => { const box = document.querySelector('.fi-value-menu').getBoundingClientRect(); return box.left >= 0 && box.right <= window.innerWidth; })()"))->toBeTrue();

    $page->script(<<<'JS'
        (() => {
            const value = [...document.querySelectorAll('.fi-record-details-sheet [data-value-menu]')].find((element) => element.innerText.includes('Advisor'));
            return value.dispatchEvent(new PointerEvent('pointerup', { bubbles: true, pointerType: 'touch' }));
        })()
        JS);

    $page->click('[data-value-menu-item="history"]')
        ->wait(1)
        ->assertVisible('.fi-value-history')
        ->assertSeeIn('.fi-value-history', 'Advisor');

    $page->keys('.fi-value-history', 'Escape')->assertMissing('.fi-value-history')->assertNoJavaScriptErrors();
});

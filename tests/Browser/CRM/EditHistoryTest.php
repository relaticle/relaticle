<?php

declare(strict_types=1);

use App\Models\People;
use App\Models\User;
use Relaticle\CustomAttributes\Livewire\ValueMenu;
use Relaticle\CustomAttributes\Services\TenantContextService;

mutates(ValueMenu::class);

pest()->group('webkit');

const JOB_TITLE_VALUE = '[class~="fi-ta-cell-custom-attributes.job-title"] [data-value-menu]';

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

    expect($page->script(menuMetrics('.fi-value-menu', '.fi-dropdown-list-item', '.fi-dropdown-list-item > svg')))->toBe([
        'rows' => [32],
        'pitch' => [32],
        'icons' => [16],
        'panelRadius' => '10px',
        'rowRadius' => ['6px'],
    ]);

    $page->click('[data-value-menu-item="history"]')
        ->wait(1)
        ->assertMissing('.fi-value-menu')
        ->assertVisible('.fi-value-history')
        ->assertSeeIn('.fi-value-history', 'Edit history')
        ->assertSeeIn('.fi-value-history', 'Manuk Minasyan')
        ->assertSeeIn('.fi-value-history', '19 Dec 2026 1:23 AM')
        ->assertSeeIn('.fi-value-history', 'Advisor');

    expect($page->script("[...document.querySelectorAll('[data-value-history-value]')].map((value) => value.innerText.trim())"))
        ->toBe(['Updated: Advisor', 'Updated: Founder']);

    $page->keys('.fi-value-history', 'Escape')->assertMissing('.fi-value-history');

    $page->rightClick(JOB_TITLE_VALUE)->assertVisible('.fi-value-menu');
    $page->keys('.fi-value-menu', 'Escape')->assertMissing('.fi-value-menu');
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

it('opens the value menu on a long press at a phone width', function (): void {
    $page = visitAs($this->user, "/app/{$this->workspace->slug}/people", 390, 844);

    $page->script(<<<'JS'
        (() => {
            const value = document.querySelector('[class~="fi-ta-cell-custom-attributes.job-title"] [data-value-menu]');
            const box = value.getBoundingClientRect();
            return value.dispatchEvent(new PointerEvent('pointerdown', { bubbles: true, pointerType: 'touch', clientX: box.left + 4, clientY: box.top + 4 }));
        })()
        JS);

    $page->wait(0.8)->assertVisible('.fi-value-menu');

    expect($page->script("(() => { const box = document.querySelector('.fi-value-menu').getBoundingClientRect(); return box.left >= 0 && box.right <= window.innerWidth; })()"))->toBeTrue();

    $page->keys('.fi-value-menu', 'Escape')->assertMissing('.fi-value-menu')->assertNoJavaScriptErrors();
});

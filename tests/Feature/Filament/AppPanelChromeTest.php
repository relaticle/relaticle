<?php

declare(strict_types=1);

use App\Filament\Pages\Dashboard;
use App\Livewire\App\AppSidebar;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Str;

mutates(AppSidebar::class);

beforeEach(function (): void {
    $this->user = User::factory()->withPersonalWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
    Filament::setTenant($this->workspace);

    $this->html = $this->get(Dashboard::getUrl(tenant: $this->workspace))->getContent();
});

it('renders the search row inside the sidebar, above the navigation', function (): void {
    $rowPosition = strpos($this->html, 'fi-sidebar-search-ctn');
    $sidebarPosition = strpos($this->html, 'fi-sidebar fi-main-sidebar');
    $navPosition = strpos($this->html, 'fi-sidebar-nav');

    expect($rowPosition)->not->toBeFalse()
        ->and($sidebarPosition)->toBeLessThan($rowPosition)
        ->and($rowPosition)->toBeLessThan($navPosition);
});

it('opens the search window from that row and renders no Filament search', function (): void {
    $rowPosition = strpos($this->html, 'fi-sidebar-search-ctn');
    $searchPosition = strpos($this->html, 'fi-sidebar-search-btn');
    $navPosition = strpos($this->html, 'fi-sidebar-nav');

    expect(substr_count($this->html, 'fi-sidebar-search-btn'))->toBe(1)
        ->and($this->html)->not->toContain('fi-global-search')
        ->and($rowPosition)->toBeLessThan($searchPosition)
        ->and($searchPosition)->toBeLessThan($navPosition);
});

it('renders exactly one notifications trigger, in that row', function (): void {
    expect(substr_count($this->html, 'fi-sidebar-notifications-btn"'))->toBe(1)
        ->and($this->html)->not->toContain('fi-topbar-database-notifications-btn')
        ->and($this->html)->not->toContain('fi-sidebar-database-notifications-btn');

    expect(strpos($this->html, 'fi-sidebar-notifications-btn'))
        ->toBeLessThan(strpos($this->html, 'fi-sidebar-nav'));
});

it('keeps database notifications enabled for the rest of the panel', function (): void {
    expect(Filament::getPanel('app')->hasDatabaseNotifications())->toBeTrue();
});

it('shows the quick actions shortcut on the search button', function (string $agent, string $keys): void {
    $html = $this->withHeader('User-Agent', $agent)->get(Dashboard::getUrl(tenant: $this->workspace))->getContent();

    expect(Str::between($html, 'fi-sidebar-search-btn', '</button>'))->toContain("<kbd>{$keys}</kbd>");
})->with([
    'mac' => ['Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7)', '⌘K'],
    'windows' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64)', 'Ctrl K'],
]);

it('mounts the search window once on every page of a workspace', function (): void {
    expect(substr_count($this->html, 'data-command-menu'))->toBe(1);
});

it('renders exactly one sidebar collapse toggle, in the sidebar above the navigation', function (): void {
    expect(substr_count($this->html, 'data-sidebar-workspace-toggle'))->toBe(1);

    expect(strpos($this->html, 'fi-sidebar fi-main-sidebar'))
        ->toBeLessThan(strpos($this->html, 'data-sidebar-workspace-toggle'))
        ->and(strpos($this->html, 'data-sidebar-workspace-toggle'))
        ->toBeLessThan(strpos($this->html, 'fi-sidebar-nav'));
});

it('renders exactly one sidebar expand toggle, at the start of the top bar', function (): void {
    expect(substr_count($this->html, 'data-sidebar-expand-toggle'))->toBe(1);

    expect(strpos($this->html, 'class="fi-topbar"'))
        ->toBeLessThan(strpos($this->html, 'data-sidebar-expand-toggle'))
        ->and(strpos($this->html, 'data-sidebar-expand-toggle'))
        ->toBeLessThan(strpos($this->html, 'fi-topbar-start'));
});

it('sizes the collapsed rail to the width that centres the navigation icons', function (): void {
    expect(Filament::getPanel('app')->getCollapsedSidebarWidth())->toBe('3rem');
});

it('sizes the open sidebar with a css length rather than a bare number', function (): void {
    expect(Filament::getPanel('app')->getSidebarWidth())->toBe('18rem');
});

it('renders a keyboard reachable resize handle inside the sidebar', function (): void {
    $handlePosition = strpos($this->html, 'fi-sidebar-resize-handle');

    expect($handlePosition)->toBeGreaterThan(strpos($this->html, 'fi-sidebar fi-main-sidebar'))
        ->and($this->html)->toContain('role="separator"')
        ->and($this->html)->toContain(__('filament/panel.sidebar.resize'));
});

it('renders the chat assistant entry points in the customer panel', function (): void {
    expect($this->html)
        ->toContain('RECORD_CHIP_ICONS')
        ->toContain('app.chat.chat-sidebar-nav')
        ->toContain('app.chat.chat-side-panel')
        ->toContain('chat:toggle-panel')
        ->toContain(__('Ask :name', ['name' => config('chat.assistant_name')]));
});

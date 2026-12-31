<?php

declare(strict_types=1);

use App\Models\User;
use App\Web\Account\Controllers\AppearanceController;
use App\Web\Settings\Controllers\AllSettingsController;

mutates(AllSettingsController::class, AppearanceController::class);
pest()->group('webkit');

beforeEach(function (): void {
    $this->withVite();
    $this->user = User::factory()->withWorkspace()->create();
    $workspace = $this->user->currentWorkspace;
    config()->set('relaticle.features.react_pages', [$workspace->getKey()]);
    $this->home = "/app/{$workspace->slug}";
});

it('keeps the chosen theme and accent and leads back to the app', function (): void {
    $chosen = '[...document.querySelectorAll("main [aria-pressed=true]")].map((choice) => choice.ariaLabel ?? choice.textContent)';
    $look = '[document.documentElement.classList.contains("dark"), document.documentElement.dataset.accent ?? null]';

    visitAs($this->user, "{$this->home}/settings/appearance", 1440, 900)
        ->click(byRole('button', 'Dark'))
        ->click(byRole('button', 'Green'))
        ->assertScript($chosen, ['Dark', 'Green'])
        ->assertScript($look, [true, 'Green'])
        ->refresh()
        ->assertScript($chosen, ['Dark', 'Green'])
        ->assertScript($look, [true, 'Green'])
        ->click(byRole('button', 'Relaticle default'))
        ->click(byRole('button', 'Light'))
        ->assertScript($look, [false, null])
        ->assertMissing('[data-slot=sidebar]')
        ->click(byRole('link', 'Back to app'))
        ->assertPathIs($this->home)
        ->assertPresent('[data-slot=sidebar]')
        ->assertNoJavaScriptErrors();
});

it('finds every setting from Home on a phone and leads back the same way', function (): void {
    visitAs($this->user, $this->home, 320, 568)
        ->click(byRole('button', 'User menu'))
        ->click(byRole('link', 'Settings'))
        ->assertPathIs("{$this->home}/settings/all")
        ->assertMissing('[role=dialog]')
        ->click(byRole('link', 'Appearance'))
        ->assertPathIs("{$this->home}/settings/appearance")
        ->assertScript('document.documentElement.scrollWidth', 320)
        ->click(byRole('link', 'Back to settings'))
        ->assertPathIs("{$this->home}/settings/all")
        ->assertScript('document.documentElement.scrollWidth', 320)
        ->click(byRole('link', 'Back to app'))
        ->assertPathIs($this->home)
        ->assertNoJavaScriptErrors();
});

it('skips to the content by keyboard and keeps what was typed', function (): void {
    $name = byRole('textbox', 'Name');

    visitAs($this->user, "{$this->home}/settings/profile", 393, 852)
        ->keys(':root', 'Tab')
        ->assertScript('document.activeElement.textContent', 'Skip to content')
        ->fill($name, 'Typed name')
        ->keys(byRole('link', 'Skip to content'), 'Enter')
        ->assertScript('document.activeElement.tagName', 'MAIN')
        ->assertScript('[location.hash, scrollY]', ['', 0])
        ->assertValue($name, 'Typed name')
        ->assertNoJavaScriptErrors();
});

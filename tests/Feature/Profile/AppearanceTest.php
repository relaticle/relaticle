<?php

declare(strict_types=1);

use App\Enums\AccentColor;
use App\Models\User;
use App\Web\Account\Controllers\AppearanceController;
use App\Web\Account\ViewModels\AppearanceViewModel;
use App\Web\Settings\Presenters\SettingsMenu;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia;

mutates(AppearanceController::class, AppearanceViewModel::class, AccentColor::class, SettingsMenu::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->page = route('app.settings.appearance', $this->user->currentWorkspace);
});

it('renders accent labels through the translation layer', function (): void {
    app('translator')->addLines(['appearance.accent_colors.Blue' => 'Azure'], 'en');

    expect($this->get($this->page)->inertiaProps('accents.1'))->toMatchArray(['name' => 'Blue', 'label' => 'Azure']);
});

it('ships a primary ramp for every accent and restores the stored accent on every page load', function (): void {
    $response = $this->get($this->page)->assertSuccessful();

    foreach (AccentColor::cases() as $accent) {
        $response->assertSee('html[data-accent="'.$accent->name.'"]', false);
    }

    $response->assertSee('--color-primary-500', false)
        ->assertSee("localStorage.getItem('accent')", false);
});

it('names every settings page in the user language', function (): void {
    $this->user->forceFill(['locale' => 'de'])->save();

    $this->get(route('app.settings.all', $this->user->currentWorkspace))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('groups.0.links', fn (Collection $links): bool => collect(['Profil', 'Sicherheit', 'Benachrichtigungen', 'Erscheinungsbild'])
            ->every(fn (string $label): bool => $links->contains('label', $label))));
});

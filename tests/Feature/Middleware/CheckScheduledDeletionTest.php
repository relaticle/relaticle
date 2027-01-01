<?php

declare(strict_types=1);

use App\Http\Middleware\CheckScheduledDeletion;
use App\Models\User;
use App\Web\Auth\Controllers\AccountDeletionController;
use App\Web\Auth\ViewModels\AccountDeletionViewModel;
use Inertia\Testing\AssertableInertia;

mutates(CheckScheduledDeletion::class, AccountDeletionController::class, AccountDeletionViewModel::class);

test('user with scheduled deletion is redirected to interstitial from the app', function (): void {
    $user = User::factory()->withPersonalWorkspace()->scheduledForDeletion()->create();

    $this->actingAs($user)
        ->get('/app')
        ->assertRedirect(route('app.scheduled-deletion'));
});

test('user without scheduled deletion is not redirected to interstitial', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();

    $response = $this->actingAs($user)->get('/app');

    expect($response->headers->get('Location'))->not->toBe(route('app.scheduled-deletion'));
});

test('interstitial page says what will be deleted', function (): void {
    $user = User::factory()->withPersonalWorkspace()->scheduledForDeletion()->create();

    $this->actingAs($user)->get(route('app.scheduled-deletion'))->assertOk()->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('Auth/ScheduledDeletion')
        ->where('workspaces', '1 sole-owned workspace and its CRM data will also be deleted.'));
});

test('interstitial footer links the configured legal pages', function (): void {
    config()->set('relaticle.legal.privacy_url', 'https://legal.example.test/privacy');
    config()->set('relaticle.legal.terms_url', 'https://legal.example.test/terms');

    $this->actingAs(User::factory()->withPersonalWorkspace()->scheduledForDeletion()->create());

    $this->get(route('app.scheduled-deletion'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('legal', [
            ['label' => __('auth.footer.privacy_policy'), 'url' => 'https://legal.example.test/privacy'],
            ['label' => __('auth.footer.terms_of_service'), 'url' => 'https://legal.example.test/terms'],
        ]));
});

test('interstitial footer shows no legal links when none are configured', function (): void {
    config()->set('relaticle.legal.privacy_url', null);
    config()->set('relaticle.legal.terms_url', null);

    $this->actingAs(User::factory()->withPersonalWorkspace()->scheduledForDeletion()->create());

    $this->get(route('app.scheduled-deletion'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('legal', [])
        ->where('copyright', fn (string $copyright): bool => str_contains($copyright, date('Y').' Relaticle')));
});

test('interstitial route lives under the app path in path mode', function (): void {
    $panelPath = config('app.app_panel_path', 'app');
    $url = route('app.scheduled-deletion');

    if (config('app.app_panel_domain')) {
        expect(parse_url($url, PHP_URL_HOST))->toBe(config('app.app_panel_domain'));
    } else {
        expect(parse_url($url, PHP_URL_PATH))->toBe("/{$panelPath}/scheduled-deletion");
    }
});

test('middleware redirect targets same host as interstitial route', function (): void {
    $user = User::factory()->withPersonalWorkspace()->scheduledForDeletion()->create();

    $response = $this->actingAs($user)->get('/app');

    $redirectUrl = $response->headers->get('Location');
    $interstitialUrl = route('app.scheduled-deletion');

    expect(parse_url($redirectUrl, PHP_URL_HOST))
        ->toBe(parse_url($interstitialUrl, PHP_URL_HOST));
});

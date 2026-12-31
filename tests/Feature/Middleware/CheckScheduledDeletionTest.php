<?php

declare(strict_types=1);

use App\Http\Middleware\CheckScheduledDeletion;
use App\Livewire\App\Profile\ScheduledDeletionInterstitial;
use App\Models\User;
use App\Support\CurrentWorkspace;
use App\Web\Auth\Controllers\AccountDeletionController;
use Filament\Facades\Filament;

mutates(CheckScheduledDeletion::class, AccountDeletionController::class);

test('user with scheduled deletion is redirected to interstitial from panel', function (): void {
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

test('interstitial component renders for user with scheduled deletion', function (): void {
    $user = User::factory()->withPersonalWorkspace()->scheduledForDeletion()->create();

    $this->actingAs($user);

    livewire(ScheduledDeletionInterstitial::class)
        ->assertSuccessful()
        ->assertSee('Your account is scheduled for deletion')
        ->assertSee('Your profile and Relaticle account will be permanently deleted.')
        ->assertSee('1 sole-owned workspace and its CRM data will also be deleted.')
        ->assertSee('Records in shared workspaces will remain without your profile.');
});

test('interstitial footer links the configured legal pages', function (): void {
    config()->set('relaticle.legal.privacy_url', 'https://legal.example.test/privacy');
    config()->set('relaticle.legal.terms_url', 'https://legal.example.test/terms');

    $this->actingAs(User::factory()->withPersonalWorkspace()->scheduledForDeletion()->create());

    livewire(ScheduledDeletionInterstitial::class)
        ->assertSee('href="https://legal.example.test/privacy"', escape: false)
        ->assertSee('href="https://legal.example.test/terms"', escape: false);
});

test('interstitial footer shows no legal links when none are configured', function (): void {
    config()->set('relaticle.legal.privacy_url', null);
    config()->set('relaticle.legal.terms_url', null);

    $this->actingAs(User::factory()->withPersonalWorkspace()->scheduledForDeletion()->create());

    livewire(ScheduledDeletionInterstitial::class)
        ->assertSeeHtml('&copy; '.date('Y').' Relaticle')
        ->assertDontSee(__('auth.footer.privacy_policy'))
        ->assertDontSee(__('auth.footer.terms_of_service'));
});

test('cancel confirmation explains that account access will be restored', function (): void {
    $user = User::factory()->withPersonalWorkspace()->scheduledForDeletion()->create();

    $this->actingAs($user);

    livewire(ScheduledDeletionInterstitial::class)
        ->mountAction('cancelDeletion')
        ->assertMountedActionModalSee('Your scheduled deletion will be cancelled.')
        ->assertMountedActionModalSee('You will regain access to your account and workspaces.');
});

test('interstitial redirects non-scheduled user to home', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();

    $this->actingAs($user);
    resolve(CurrentWorkspace::class)->set($user->personalWorkspace());

    livewire(ScheduledDeletionInterstitial::class)
        ->assertRedirect(Filament::getHomeUrl());
});

test('user can cancel deletion from interstitial', function (): void {
    $user = User::factory()->withPersonalWorkspace()->scheduledForDeletion()->create();

    $this->actingAs($user);
    resolve(CurrentWorkspace::class)->set($user->personalWorkspace());

    livewire(ScheduledDeletionInterstitial::class)
        ->call('cancelDeletion')
        ->assertRedirect(Filament::getHomeUrl());

    expect($user->refresh()->scheduled_deletion_at)->toBeNull();
});

test('interstitial route lives under panel path in path mode', function (): void {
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

test('user can logout from interstitial', function (): void {
    $user = User::factory()->withPersonalWorkspace()->scheduledForDeletion()->create();

    $this->actingAs($user);

    livewire(ScheduledDeletionInterstitial::class)
        ->call('logout')
        ->assertRedirect(route('app.login'));
});

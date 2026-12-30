<?php

declare(strict_types=1);

use App\Filament\Pages\Dashboard;
use App\Http\Middleware\RequireIdentityConfirmation;
use App\Livewire\App\Profile\ManageMfa;
use App\Models\User;
use App\Support\Auth\AuthenticationSession;
use Illuminate\Support\Facades\Exceptions;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Laravel\Jetstream\Http\Livewire\TwoFactorAuthenticationForm;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;

mutates(User::class, RequireIdentityConfirmation::class);

test('two factor authentication can be enabled', function (): void {
    $this->actingAs($user = User::factory()->create()->fresh());

    $this->withSession(['auth.password_confirmed_at' => time()]);

    Livewire::test(TwoFactorAuthenticationForm::class)
        ->call('enableTwoFactorAuthentication');

    $user = $user->fresh();

    expect($user->two_factor_secret)->not->toBeNull();
    expect($user->recoveryCodes())->toHaveCount(8);
})->skip(function (): bool {
    return ! Features::canManageTwoFactorAuthentication();
}, 'Two factor authentication is not enabled.');

test('recovery codes can be regenerated', function (): void {
    $this->actingAs($user = User::factory()->withConfirmedMfa()->create()->fresh());

    $this->withSession(['auth.password_confirmed_at' => time()]);

    $component = Livewire::test(TwoFactorAuthenticationForm::class)
        ->call('regenerateRecoveryCodes');

    $user = $user->fresh();

    $component->call('regenerateRecoveryCodes');

    expect($user->recoveryCodes())->toHaveCount(8);
    expect(array_diff($user->recoveryCodes(), $user->fresh()->recoveryCodes()))->toHaveCount(8);
})->skip(function (): bool {
    return ! Features::canManageTwoFactorAuthentication();
}, 'Two factor authentication is not enabled.');

test('two factor authentication can be disabled', function (): void {
    $this->actingAs($user = User::factory()->withConfirmedMfa()->create()->fresh());

    $this->withSession(['auth.password_confirmed_at' => time()]);

    $component = Livewire::test(TwoFactorAuthenticationForm::class);

    expect($user->fresh()->two_factor_secret)->not->toBeNull();

    $component->call('disableTwoFactorAuthentication');

    expect($user->fresh()->two_factor_secret)->toBeNull();
})->skip(function (): bool {
    return ! Features::canManageTwoFactorAuthentication();
}, 'Two factor authentication is not enabled.');

test('confirming TOTP enrollment marks the session complete so the next request is not force-logged-out', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);
    $this->withSession(['auth.password_confirmed_at' => time()]);

    $component = Livewire::test(TwoFactorAuthenticationForm::class)
        ->call('enableTwoFactorAuthentication');

    $secret = Fortify::currentEncrypter()->decrypt($user->fresh()->two_factor_secret);
    $code = resolve(Google2FA::class)->getCurrentOtp($secret);

    $component->set('code', $code)->call('confirmTwoFactorAuthentication');

    expect($user->fresh()->two_factor_confirmed_at)->not->toBeNull();

    $this->get(Dashboard::getUrl(['tenant' => $user->currentWorkspace]))->assertOk();
    $this->assertAuthenticatedAs($user);
})->skip(function (): bool {
    return ! Features::canManageTwoFactorAuthentication();
}, 'Two factor authentication is not enabled.');

test('disabling MFA through the direct Fortify route requires its own proven manage_mfa grant, not just a generic confirmation', function (): void {
    $user = User::factory()->withConfirmedMfa()->create();
    $this->actingAs($user);
    AuthenticationSession::markComplete($user);

    $this->deleteJson(route('two-factor.disable'))
        ->assertStatus(423)
        ->assertJson(['message' => __('auth.confirm.required')]);

    $secret = Fortify::currentEncrypter()->decrypt($user->two_factor_secret);
    $code = resolve(Google2FA::class)->getCurrentOtp($secret);

    $this->postJson(route('password.confirm.store'), ['password' => 'password', 'code' => $code])
        ->assertNoContent();

    $this->deleteJson(route('two-factor.disable'))
        ->assertUnprocessable()
        ->assertJson(['message' => __('auth.confirm.required')]);

    expect($user->fresh()->two_factor_secret)->not->toBeNull();

    AuthenticationSession::startOperation($user, 'manage_mfa', 'disable');
    AuthenticationSession::proveOperation($user, 'manage_mfa', 'disable');

    $this->deleteJson(route('two-factor.disable'))
        ->assertOk();

    expect($user->fresh()->two_factor_secret)->toBeNull();
})->skip(function (): bool {
    return ! Features::canManageTwoFactorAuthentication();
}, 'Two factor authentication is not enabled.');

test('a generic identity confirmation cannot disclose the two-factor secret', function (): void {
    $user = User::factory()->withConfirmedMfa()->create();
    $secret = Fortify::currentEncrypter()->decrypt($user->two_factor_secret);
    $this->actingAs($user);
    AuthenticationSession::markComplete($user);

    $this->getJson(route('two-factor.secret-key'))->assertStatus(423);

    $code = resolve(Google2FA::class)->getCurrentOtp($secret);
    $this->postJson(route('password.confirm.store'), ['password' => 'password', 'code' => $code])
        ->assertNoContent();

    $this->getJson(route('two-factor.secret-key'))
        ->assertUnprocessable()
        ->assertJson(['message' => __('auth.confirm.required')]);
})->skip(function (): bool {
    return ! Features::canManageTwoFactorAuthentication();
}, 'Two factor authentication is not enabled.');

test('a generic identity confirmation cannot rotate the recovery codes', function (): void {
    $user = User::factory()->withConfirmedMfa()->create();
    $secret = Fortify::currentEncrypter()->decrypt($user->two_factor_secret);
    $before = $user->recoveryCodes();
    $this->actingAs($user);
    AuthenticationSession::markComplete($user);

    $code = resolve(Google2FA::class)->getCurrentOtp($secret);
    $this->postJson(route('password.confirm.store'), ['password' => 'password', 'code' => $code])
        ->assertNoContent();

    $this->postJson(route('two-factor.regenerate-recovery-codes'))
        ->assertUnprocessable()
        ->assertJson(['message' => __('auth.confirm.required')]);

    $this->getJson(route('two-factor.recovery-codes'))
        ->assertUnprocessable();

    expect($user->fresh()->recoveryCodes())->toBe($before);
})->skip(function (): bool {
    return ! Features::canManageTwoFactorAuthentication();
}, 'Two factor authentication is not enabled.');

test('a proven manage_mfa grant still reaches the two-factor secret', function (): void {
    $user = User::factory()->withConfirmedMfa()->create();
    $secret = Fortify::currentEncrypter()->decrypt($user->two_factor_secret);
    $this->actingAs($user);
    AuthenticationSession::markComplete($user);

    $code = resolve(Google2FA::class)->getCurrentOtp($secret);
    $this->postJson(route('password.confirm.store'), ['password' => 'password', 'code' => $code])
        ->assertNoContent();

    AuthenticationSession::startOperation($user, 'manage_mfa', 'show_secret_key');
    AuthenticationSession::proveOperation($user, 'manage_mfa', 'show_secret_key');

    $this->getJson(route('two-factor.secret-key'))
        ->assertOk()
        ->assertJson(['secretKey' => $secret]);
})->skip(function (): bool {
    return ! Features::canManageTwoFactorAuthentication();
}, 'Two factor authentication is not enabled.');

test('a recovery-code viewing confirmation cannot authorize another MFA operation', function (string $method, string $routeName): void {
    $this->freezeTime();
    $user = User::factory()->withWorkspace()->withConfirmedMfa()->create();
    $this->actingAs($user);
    AuthenticationSession::markComplete($user);
    $secret = Fortify::currentEncrypter()->decrypt($user->two_factor_secret);
    $recoveryCodes = $user->recoveryCodes();
    $exceptionHandler = Exceptions::handler();
    Livewire::test(ManageMfa::class)->mountAction('showRecoveryCodes');
    Exceptions::setHandler($exceptionHandler);

    $this->postJson(route('password.confirm.store'), [
        'password' => 'password',
        'code' => resolve(Google2FA::class)->getCurrentOtp($secret),
    ])->assertNoContent();

    $this->json($method, route($routeName))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('identity');

    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
    expect($user->fresh()->recoveryCodes())->toBe($recoveryCodes);
})->with([
    'disable MFA' => ['DELETE', 'two-factor.disable'],
    'regenerate recovery codes' => ['POST', 'two-factor.regenerate-recovery-codes'],
    'show the secret' => ['GET', 'two-factor.secret-key'],
    'show the QR code' => ['GET', 'two-factor.qr-code'],
]);

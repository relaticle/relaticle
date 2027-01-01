<?php

declare(strict_types=1);

use App\Http\Middleware\RequireIdentityConfirmation;
use App\Models\User;
use App\Support\Auth\AuthenticationSession;
use App\Web\Account\Controllers\IdentityCheckController;
use App\Web\Account\Controllers\TwoFactorController;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use PragmaRX\Google2FA\Google2FA;

mutates(User::class, RequireIdentityConfirmation::class, TwoFactorController::class, IdentityCheckController::class);

test('two factor authentication can be disabled with its own proof', function (): void {
    $user = User::factory()->withWorkspace()->withConfirmedMfa()->create();
    $this->actingAs($user);
    AuthenticationSession::markComplete($user);
    $account = route('app.frame.account.two-factor.destroy', $user->currentWorkspace);

    $this->deleteJson($account)->assertJsonValidationErrorFor('identity');
    AuthenticationSession::startOperation($user, 'manage_mfa', 'disable');
    AuthenticationSession::proveOperation($user, 'manage_mfa', 'disable');
    $this->delete($account)->assertRedirect();

    expect($user->fresh()->two_factor_secret)->toBeNull();
});

test('confirming TOTP enrollment marks the session complete so the next request is not force-logged-out', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);
    AuthenticationSession::markComplete($user);
    AuthenticationSession::startOperation($user, 'manage_mfa', 'enable');
    AuthenticationSession::proveOperation($user, 'manage_mfa', 'enable');

    $secret = $this->postJson(route('app.frame.account.two-factor.store', $user->currentWorkspace))->assertOk()->json('enrollment.secret');
    $this->putJson(route('app.frame.account.two-factor.update', $user->currentWorkspace), ['secret' => $secret, 'code' => resolve(Google2FA::class)->getCurrentOtp($secret)])->assertOk();

    expect($user->fresh()->two_factor_confirmed_at)->not->toBeNull();
    $this->get(route('app.home', $user->currentWorkspace))->assertOk();
    $this->assertAuthenticatedAs($user);
});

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
    $this->postJson(route('app.frame.account.identity.store', $user->currentWorkspace), ['change' => 'show_recovery_codes'])->assertOk();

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

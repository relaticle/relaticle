<?php

declare(strict_types=1);

use App\Actions\Auth\ConfirmMfaEnrollment;
use App\Actions\Auth\VerifyTotpCode;
use App\Domain\Account\Actions\StartMfaEnrollment;
use App\Enums\SocialiteProvider;
use App\Models\User;
use App\Models\UserSocialAccount;
use App\Support\Auth\AuthenticationSession;
use App\Web\Account\Controllers\IdentityCheckController;
use App\Web\Account\Controllers\RecoveryCodeController;
use App\Web\Account\Controllers\TwoFactorController;
use App\Web\Account\Presenters\IdentityProps;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Laravel\Fortify\Fortify;
use Laravel\Socialite\Facades\Socialite;
use PragmaRX\Google2FA\Google2FA;

mutates(
    TwoFactorController::class,
    RecoveryCodeController::class,
    IdentityCheckController::class,
    IdentityProps::class,
    StartMfaEnrollment::class,
    ConfirmMfaEnrollment::class,
    VerifyTotpCode::class,
);

beforeEach(function (): void {
    $this->signIn = function (User $user): User {
        $this->actingAs($user);
        AuthenticationSession::markComplete($user);

        return $user;
    };
    $this->prove = fn (User $user, string $change, array $proof = ['password' => 'password']): TestResponse => $this->postJson(route('app.frame.account.identity.store', $user->currentWorkspace), ['change' => $change, ...$proof]);
    $this->twoFactor = fn (User $user): string => route('app.frame.account.two-factor.store', $user->currentWorkspace);
    $this->enrol = function (User $user): string {
        ($this->prove)($user, 'enable_mfa')->assertExactJson(['isProven' => true]);

        return $this->postJson(($this->twoFactor)($user))->assertOk()->json('enrollment.secret');
    };
});

test('the security page reports whether two-factor is on', function (bool $isOn): void {
    $factory = User::factory()->withWorkspace();
    $user = ($this->signIn)(($isOn ? $factory->withConfirmedMfa() : $factory)->create());

    $this->get(route('app.settings.security', $user->currentWorkspace))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('identity.hasMfa', $isOn));
})->with(['off' => false, 'on' => true]);

test('a wrong password cannot start enrolment', function (): void {
    $user = ($this->signIn)(User::factory()->withWorkspace()->create());

    ($this->prove)($user, 'enable_mfa', ['password' => 'not-my-password'])->assertJsonValidationErrorFor('password');
    $this->postJson(($this->twoFactor)($user))->assertJsonValidationErrorFor('identity');

    expect($user->fresh()->two_factor_secret)->toBeNull();
});

test('confirming a valid code turns two-factor on and spends the proof', function (): void {
    $user = ($this->signIn)(User::factory()->withWorkspace()->create());
    $secret = ($this->enrol)($user);

    $this->putJson(($this->twoFactor)($user), ['secret' => $secret, 'code' => resolve(Google2FA::class)->getCurrentOtp($secret)])->assertOk();

    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue()
        ->and(AuthenticationSession::pendingOperation())->toBe([]);
    $this->postJson(($this->twoFactor)($user))->assertJsonValidationErrorFor('identity');
});

test('re-enrolling accepts a code from the new secret in the same time step', function (): void {
    $google2fa = resolve(Google2FA::class);
    $user = ($this->signIn)(User::factory()->withWorkspace()->create());
    $firstSecret = ($this->enrol)($user);
    $this->putJson(($this->twoFactor)($user), ['secret' => $firstSecret, 'code' => $google2fa->getCurrentOtp($firstSecret)])->assertOk();

    $nextStep = $google2fa->getTimestamp() + 1;
    ($this->prove)($user, 'disable_mfa', ['password' => 'password', 'code' => $google2fa->oathTotp($firstSecret, $nextStep)])->assertExactJson(['isProven' => true]);
    $this->delete(($this->twoFactor)($user))->assertRedirect();
    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeFalse();

    $secondSecret = ($this->enrol)($user);
    $this->putJson(($this->twoFactor)($user), ['secret' => $secondSecret, 'code' => $google2fa->oathTotp($secondSecret, $nextStep)])->assertOk();

    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
});

test('setup rejects a code for an authenticator replaced in another tab', function (): void {
    $this->freezeTime();
    $user = ($this->signIn)(User::factory()->withWorkspace()->create());
    $firstSecret = ($this->enrol)($user);
    $secondSecret = ($this->enrol)($user);

    $this->putJson(($this->twoFactor)($user), ['secret' => $firstSecret, 'code' => resolve(Google2FA::class)->getCurrentOtp($firstSecret)])
        ->assertJsonValidationErrorFor('code');

    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeFalse()
        ->and(Fortify::currentEncrypter()->decrypt($user->fresh()->two_factor_secret))->toBe($secondSecret);

    $this->putJson(($this->twoFactor)($user), ['secret' => $secondSecret, 'code' => resolve(Google2FA::class)->getCurrentOtp($secondSecret)])->assertOk();

    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
});

test('a member who signs in with a recovery code can turn two-factor off with another recovery code', function (): void {
    $user = User::factory()->withWorkspace()->withConfirmedMfa()->create();
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('two-factor.login'));
    $this->post(route('two-factor.login.store'), ['recovery_code' => 'recovery-code-one'])->assertRedirect();
    $this->assertAuthenticatedAs($user);

    ($this->prove)($user, 'disable_mfa', ['password' => 'password', 'recovery_code' => 'recovery-code-two'])->assertExactJson(['isProven' => true]);
    $this->delete(($this->twoFactor)($user))->assertInertiaFlash('toast.title', __('profile.sections.mfa.disabled_notification'));

    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeFalse()
        ->and($user->fresh()->two_factor_secret)->toBeNull()
        ->and($user->fresh()->two_factor_recovery_codes)->toBeNull();
});

test('a wrong password or an unknown recovery code spends no recovery code and leaves two-factor on', function (array $proof, string $field): void {
    $user = ($this->signIn)(User::factory()->withWorkspace()->withConfirmedMfa()->create());
    $codes = $user->recoveryCodes();

    ($this->prove)($user, 'disable_mfa', $proof)->assertJsonValidationErrorFor($field);
    $this->deleteJson(($this->twoFactor)($user))->assertJsonValidationErrorFor('identity');

    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue()
        ->and($user->fresh()->recoveryCodes())->toBe($codes);
})->with([
    'a wrong password' => [['password' => 'incorrect-password', 'recovery_code' => 'recovery-code-one'], 'password'],
    'an unknown recovery code' => [['password' => 'password', 'recovery_code' => 'invalid-recovery-code'], 'recovery_code'],
]);

test('a member who only has a provider and two-factor comes back from both proofs with the change already proven', function (string $change, string $method, string $route, int $status): void {
    $user = ($this->signIn)(User::factory()->withWorkspace()->withConfirmedMfa()->socialOnly()->create());
    $account = UserSocialAccount::factory()->create(['user_id' => $user->id, 'provider_name' => SocialiteProvider::GOOGLE->value]);
    $page = route('app.settings.security', $user->currentWorkspace);

    $url = ($this->prove)($user, $change, ['provider' => 'google'])->assertOk()->json('url');
    $this->from($page)->get($url)->assertRedirect();
    Socialite::fake('google', makeSocialiteUser((string) $account->provider_id, $user->name, $user->email));
    $this->get(route('auth.socialite.confirm.callback', ['provider' => 'google', 'code' => 'accepted']))
        ->assertRedirect(route('identity.confirm.mfa'));

    $secret = Fortify::currentEncrypter()->decrypt((string) $user->two_factor_secret);
    $this->post(route('identity.confirm.mfa.store'), ['code' => resolve(Google2FA::class)->getCurrentOtp($secret)])->assertRedirect();

    $this->get($page)->assertInertia(fn (AssertableInertia $inertia): AssertableInertia => $inertia->where('identity.resumed', ['change' => $change, 'target' => null]));
    ($this->prove)($user, $change, [])->assertExactJson(['isProven' => true]);
    $this->json($method, route($route, $user->currentWorkspace))->assertStatus($status);

    expect(AuthenticationSession::pendingOperation())->toBe([]);
})->with([
    'two-factor off' => ['disable_mfa', 'DELETE', 'app.frame.account.two-factor.destroy', 302],
    'the recovery codes' => ['show_recovery_codes', 'GET', 'app.frame.account.recovery-codes.index', 200],
    'new recovery codes' => ['regenerate_recovery_codes', 'POST', 'app.frame.account.recovery-codes.store', 200],
]);

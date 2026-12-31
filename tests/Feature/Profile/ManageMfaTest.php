<?php

declare(strict_types=1);

use App\Actions\Auth\ConfirmMfaEnrollment;
use App\Actions\Auth\VerifyTotpCode;
use App\Enums\SocialiteProvider;
use App\Livewire\App\Profile\ManageMfa;
use App\Models\User;
use App\Models\UserSocialAccount;
use App\Support\Auth\AuthenticationSession;
use App\Web\Account\Controllers\TwoFactorController;
use Filament\Actions\Testing\TestAction;
use Laravel\Fortify\Fortify;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;

mutates(TwoFactorController::class, ConfirmMfaEnrollment::class, VerifyTotpCode::class);

test('the section renders and reports that MFA is off', function (): void {
    $this->actingAs(User::factory()->withWorkspace()->create());

    Livewire::test(ManageMfa::class)
        ->assertSuccessful()
        ->assertSee(__('profile.sections.mfa.title'))
        ->assertSee(__('profile.sections.mfa.status_disabled'));
});

test('the section reports that MFA is on for an enrolled user', function (): void {
    $this->actingAs(User::factory()->withWorkspace()->withConfirmedMfa()->create());

    Livewire::test(ManageMfa::class)
        ->assertSuccessful()
        ->assertSee(__('profile.sections.mfa.status_enabled'));
});

test('enrolling requires an identity proof and does not enforce MFA until a code is confirmed', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);

    $component = Livewire::test(ManageMfa::class)
        ->callAction(TestAction::make('enableMfa'), ['password' => 'password'])
        ->assertActionMounted('confirmMfa');

    $component->assertMountedActionModalSee($component->get('pendingSecret'))
        ->assertMountedActionModalSeeHtml('autofocus');

    expect($component->get('pendingSecret'))->not->toBeNull()
        ->and($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeFalse();
});

test('a wrong password cannot start enrolment', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);

    Livewire::test(ManageMfa::class)
        ->callAction(TestAction::make('enableMfa'), ['password' => 'not-my-password'])
        ->assertHasActionErrors(['password']);

    expect($user->fresh()->two_factor_secret)->toBeNull();
});

test('confirming a valid code turns MFA on and spends the grant', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);

    $component = Livewire::test(ManageMfa::class)
        ->callAction(TestAction::make('enableMfa'), ['password' => 'password'])
        ->assertActionMounted('confirmMfa');

    $secret = $component->get('pendingSecret');
    $code = resolve(Google2FA::class)->getCurrentOtp($secret);

    $component->setActionData(['code' => $code])
        ->callMountedAction()
        ->assertActionMounted('saveRecoveryCodes')
        ->assertMountedActionModalSee($user->fresh()->recoveryCodes()[0]);

    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue()
        ->and(AuthenticationSession::pendingOperation())->toBe([]);
});

test('re-enrolling accepts a code from the new secret in the same time step', function (): void {
    $google2fa = resolve(Google2FA::class);
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);

    $first = Livewire::test(ManageMfa::class)
        ->callAction(TestAction::make('enableMfa'), ['password' => 'password']);
    $firstSecret = $first->get('pendingSecret');
    $first->setActionData(['code' => $google2fa->getCurrentOtp($firstSecret)])
        ->callMountedAction();
    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();

    $nextStep = $google2fa->getTimestamp() + 1;
    $this->actingAs($user->fresh());
    Livewire::test(ManageMfa::class)
        ->callAction(TestAction::make('disableMfa'), [
            'password' => 'password',
            'code' => $google2fa->oathTotp($firstSecret, $nextStep),
        ]);
    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeFalse();

    $second = Livewire::test(ManageMfa::class)
        ->callAction(TestAction::make('enableMfa'), ['password' => 'password']);
    $second->setActionData(['code' => $google2fa->oathTotp($second->get('pendingSecret'), $nextStep)])
        ->callMountedAction()
        ->assertActionMounted('saveRecoveryCodes');

    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
});

test('an invalid code leaves MFA off', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);

    Livewire::test(ManageMfa::class)
        ->callAction(TestAction::make('enableMfa'), ['password' => 'password'])
        ->assertActionMounted('confirmMfa')
        ->setActionData(['code' => '000000'])
        ->callMountedAction()
        ->assertHasActionErrors(['code'])
        ->assertActionMounted('confirmMfa');

    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeFalse();
});

test('setup rejects a code for an authenticator replaced in another tab', function (): void {
    $this->freezeTime();
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);

    $firstTab = Livewire::test(ManageMfa::class)
        ->callAction('enableMfa', ['password' => 'password']);
    $firstSecret = $firstTab->get('pendingSecret');
    $secondTab = Livewire::test(ManageMfa::class)
        ->callAction('enableMfa', ['password' => 'password']);
    $secondSecret = $secondTab->get('pendingSecret');

    $firstTab->setActionData(['code' => resolve(Google2FA::class)->getCurrentOtp($firstSecret)])
        ->callMountedAction()
        ->assertActionMounted('confirmMfa')
        ->assertHasActionErrors(['code']);

    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeFalse();
    expect(Fortify::currentEncrypter()->decrypt($user->fresh()->two_factor_secret))->toBe($secondSecret);

    $secondTab->setActionData(['code' => resolve(Google2FA::class)->getCurrentOtp($secondSecret)])
        ->callMountedAction()
        ->assertActionMounted('saveRecoveryCodes');

    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
});

test('a stale settings tab cannot replace an enrolled authenticator', function (): void {
    $this->freezeTime();
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);
    $staleTab = Livewire::test(ManageMfa::class);
    $activeTab = Livewire::test(ManageMfa::class)
        ->callAction('enableMfa', ['password' => 'password']);
    $secret = $activeTab->get('pendingSecret');
    $activeTab->setActionData(['code' => resolve(Google2FA::class)->getCurrentOtp($secret)])
        ->callMountedAction();
    $this->travel(1)->minutes();
    $this->actingAs($user->fresh());

    $staleTab->callAction('enableMfa', [
        'password' => 'password',
        'code' => resolve(Google2FA::class)->getCurrentOtp($secret),
    ]);

    expect(Fortify::currentEncrypter()->decrypt($user->fresh()->two_factor_secret))->toBe($secret);
    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
});

test('turning MFA off requires the password and the current code', function (): void {
    $user = User::factory()->withWorkspace()->withConfirmedMfa()->create();
    $secret = Fortify::currentEncrypter()->decrypt($user->two_factor_secret);
    $this->actingAs($user);

    Livewire::test(ManageMfa::class)
        ->callAction(TestAction::make('disableMfa'), [
            'password' => 'password',
            'code' => resolve(Google2FA::class)->getCurrentOtp($secret),
        ]);

    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeFalse();
});

test('a wrong password cannot turn MFA off', function (): void {
    $user = User::factory()->withWorkspace()->withConfirmedMfa()->create();
    $secret = Fortify::currentEncrypter()->decrypt($user->two_factor_secret);
    $this->actingAs($user);

    Livewire::test(ManageMfa::class)
        ->callAction(TestAction::make('disableMfa'), [
            'password' => 'wrong-password',
            'code' => resolve(Google2FA::class)->getCurrentOtp($secret),
        ])
        ->assertHasActionErrors(['password']);

    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
});

test('recovery codes are only revealed after a fresh proof', function (): void {
    $user = User::factory()->withWorkspace()->withConfirmedMfa()->create();
    $secret = Fortify::currentEncrypter()->decrypt($user->two_factor_secret);
    $this->actingAs($user);

    $component = Livewire::test(ManageMfa::class);

    expect($component->get('revealedRecoveryCodes'))->toBe([]);

    $component->callAction(TestAction::make('showRecoveryCodes'), [
        'password' => 'password',
        'code' => resolve(Google2FA::class)->getCurrentOtp($secret),
    ]);

    expect($component->get('revealedRecoveryCodes'))->not->toBe([]);
});

test('regenerating recovery codes replaces the previous set', function (): void {
    $user = User::factory()->withWorkspace()->withConfirmedMfa()->create();
    $secret = Fortify::currentEncrypter()->decrypt($user->two_factor_secret);
    $before = $user->recoveryCodes();
    $this->actingAs($user);

    Livewire::test(ManageMfa::class)
        ->callAction(TestAction::make('regenerateRecoveryCodes'), [
            'password' => 'password',
            'code' => resolve(Google2FA::class)->getCurrentOtp($secret),
        ]);

    expect($user->fresh()->recoveryCodes())->not->toBe($before);
});

test('cancelling setup clears the secret and keeps MFA off', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);

    Livewire::test(ManageMfa::class)
        ->callAction(TestAction::make('enableMfa'), ['password' => 'password'])
        ->call('unmountAction')
        ->assertSet('pendingSecret', null)
        ->assertSet('pendingQrSvg', null)
        ->assertActionHidden('confirmMfa');

    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeFalse();
});

test('leaving recovery codes hides them while leaving MFA on', function (string $method): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);
    $component = Livewire::test(ManageMfa::class)
        ->callAction(TestAction::make('enableMfa'), ['password' => 'password']);
    $code = resolve(Google2FA::class)->getCurrentOtp($component->get('pendingSecret'));

    $component->setActionData(['code' => $code])
        ->callMountedAction()
        ->assertActionMounted('saveRecoveryCodes')
        ->call($method)
        ->assertSet('revealedRecoveryCodes', [])
        ->assertSet('pendingSecret', null)
        ->assertSet('mountedActions', [])
        ->assertDontSee($user->fresh()->recoveryCodes()[0]);

    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
})->with(['finish' => 'callMountedAction', 'close' => 'unmountAction']);

test('a user who signs in with a recovery code can disable MFA with another recovery code', function (): void {
    $user = User::factory()->withWorkspace()->withConfirmedMfa()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('two-factor.login'));
    $this->post(route('two-factor.login.store'), ['recovery_code' => 'recovery-code-one'])
        ->assertRedirect();
    $this->assertAuthenticatedAs($user);

    Livewire::test(ManageMfa::class)
        ->callAction('disableMfa', [
            'password' => 'password',
            'use_recovery_code' => true,
            'recovery_code' => 'recovery-code-two',
        ])
        ->assertHasNoActionErrors()
        ->assertNotified(__('profile.sections.mfa.disabled_notification'));

    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeFalse()
        ->and($user->fresh()->two_factor_secret)->toBeNull()
        ->and($user->fresh()->two_factor_recovery_codes)->toBeNull();
});

test('a wrong password does not spend a recovery code while disabling MFA', function (): void {
    $user = User::factory()->withWorkspace()->withConfirmedMfa()->create();
    $this->actingAs($user);
    $codes = $user->recoveryCodes();

    Livewire::test(ManageMfa::class)
        ->callAction('disableMfa', [
            'password' => 'incorrect-password',
            'use_recovery_code' => true,
            'recovery_code' => 'recovery-code-one',
        ])
        ->assertHasActionErrors(['password']);

    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue()
        ->and($user->fresh()->recoveryCodes())->toBe($codes);
});

test('an invalid recovery code cannot disable MFA', function (): void {
    $user = User::factory()->withWorkspace()->withConfirmedMfa()->create();
    $this->actingAs($user);
    $codes = $user->recoveryCodes();

    Livewire::test(ManageMfa::class)
        ->callAction('disableMfa', [
            'password' => 'password',
            'use_recovery_code' => true,
            'recovery_code' => 'invalid-recovery-code',
        ])
        ->assertHasActionErrors(['recovery_code']);

    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue()
        ->and($user->fresh()->recoveryCodes())->toBe($codes);
});

test('a provider-only user returns from confirmation with the enrolment modal already open', function (): void {
    $user = User::factory()->withWorkspace()->socialOnly()->create();
    $this->actingAs($user);
    $account = UserSocialAccount::factory()->create([
        'user_id' => $user->id,
        'provider_name' => SocialiteProvider::GOOGLE->value,
    ]);

    Livewire::test(ManageMfa::class)
        ->mountAction('enableMfa')
        ->mountAction('confirmWithGoogle');

    $this->get(route('auth.socialite.confirm.redirect', ['provider' => 'google']))->assertRedirect();
    Socialite::fake('google', (new SocialiteUser)->map([
        'id' => $account->provider_id,
        'name' => $user->name,
        'email' => $user->email,
    ]));
    $this->get(route('auth.socialite.confirm.callback', ['provider' => 'google', 'code' => 'accepted']))->assertRedirect();

    Livewire::test(ManageMfa::class)
        ->assertActionMounted('enableMfa')
        ->assertMountedActionModalDontSee(__('auth.confirm.continue_with_provider', ['provider' => 'Google']))
        ->callMountedAction()
        ->assertHasNoActionErrors()
        ->assertActionMounted('confirmMfa');
});

test('a provider-only user returns from confirmation with the mfa action already open', function (string $action): void {
    $user = User::factory()->withWorkspace()->withConfirmedMfa()->socialOnly()->create();
    $this->actingAs($user);
    AuthenticationSession::markComplete($user);
    $account = UserSocialAccount::factory()->create([
        'user_id' => $user->id,
        'provider_name' => SocialiteProvider::GOOGLE->value,
    ]);

    Livewire::test(ManageMfa::class)
        ->mountAction($action)
        ->mountAction('confirmWithGoogle');
    $grantId = AuthenticationSession::pendingOperation()['id'];

    $this->get(route('auth.socialite.confirm.redirect', ['provider' => 'google']))->assertRedirect();
    Socialite::fake('google', (new SocialiteUser)->map([
        'id' => $account->provider_id,
        'name' => $user->name,
        'email' => $user->email,
    ]));
    $this->get(route('auth.socialite.confirm.callback', ['provider' => 'google', 'code' => 'accepted']))
        ->assertRedirect(route('identity.confirm.mfa'));

    $secret = Fortify::currentEncrypter()->decrypt((string) $user->two_factor_secret);
    $this->post(route('identity.confirm.mfa.store'), [
        'code' => resolve(Google2FA::class)->getCurrentOtp($secret),
    ])->assertRedirect();

    Livewire::test(ManageMfa::class)
        ->assertActionMounted($action)
        ->assertMountedActionModalDontSee(__('auth.confirm.continue_with_provider', ['provider' => 'Google']))
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect(AuthenticationSession::pendingOperation())->toBe([])
        ->and($grantId)->not->toBeEmpty();
})->with(['disableMfa', 'showRecoveryCodes', 'regenerateRecoveryCodes']);

<?php

declare(strict_types=1);

use App\Actions\Auth\ConfirmIdentity;
use App\Actions\Fortify\UpdateUserPassword;
use App\Enums\SocialiteProvider;
use App\Http\Controllers\Auth\IdentityConfirmationController;
use App\Models\User;
use App\Models\UserSocialAccount;
use App\Support\Auth\AuthenticationSession;
use App\Web\Account\Controllers\IdentityCheckController;
use App\Web\Account\Controllers\PasswordController;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Laravel\Fortify\Fortify;
use Laravel\Socialite\Facades\Socialite;
use PragmaRX\Google2FA\Google2FA;

mutates(
    PasswordController::class,
    IdentityCheckController::class,
    UpdateUserPassword::class,
    IdentityConfirmationController::class,
    ConfirmIdentity::class,
);

beforeEach(function (): void {
    $this->member = function (User $user): User {
        $this->actingAs($user);
        AuthenticationSession::markComplete($user);

        return $user;
    };
    $this->prove = fn (User $user, array $proof = ['password' => 'password']): TestResponse => $this->postJson(route('app.frame.account.identity.store', $user->currentWorkspace), ['change' => 'set_password', ...$proof]);
    $this->setPassword = fn (User $user, string $password = 'new-password'): TestResponse => $this->putJson(route('app.frame.account.password.update', $user->currentWorkspace), ['password' => $password, 'password_confirmation' => $password]);
});

test('a wrong current password changes nothing', function (): void {
    $user = ($this->member)(User::factory()->withWorkspace()->create());

    ($this->prove)($user, ['password' => 'wrong-password'])->assertJsonValidationErrorFor('password');
    ($this->setPassword)($user)->assertJsonValidationErrorFor('identity');

    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
});

test('a member without a password cannot set one without a proof of identity', function (): void {
    $user = ($this->member)(User::factory()->withWorkspace()->socialOnly()->create());

    ($this->prove)($user, [])->assertExactJson(['isProven' => false]);
    ($this->setPassword)($user)->assertJsonValidationErrorFor('identity');

    expect($user->fresh()->password)->toBeNull();
});

test('a member who set a password after signing up with a provider is asked for it', function (): void {
    $user = User::factory()->withWorkspace()->socialOnly()->create();
    $user->forceFill(['password' => Hash::make('my-password')])->save();
    ($this->member)($user);

    $this->get(route('app.settings.security', $user->currentWorkspace))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('identity.hasPassword', true));
    ($this->prove)($user, [])->assertExactJson(['isProven' => false]);
    ($this->prove)($user, ['password' => 'my-password'])->assertExactJson(['isProven' => true]);
});

test('a member with two-factor gives the code before a new password is saved', function (): void {
    $this->freezeTime();
    $user = ($this->member)(User::factory()->withWorkspace()->withConfirmedMfa()->create());
    $secret = Fortify::currentEncrypter()->decrypt($user->two_factor_secret);

    ($this->prove)($user)->assertJsonValidationErrorFor('code');
    ($this->setPassword)($user)->assertJsonValidationErrorFor('identity');
    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();

    ($this->prove)($user, ['password' => 'password', 'code' => resolve(Google2FA::class)->getCurrentOtp($secret)])->assertExactJson(['isProven' => true]);
    $this->put(route('app.frame.account.password.update', $user->currentWorkspace), ['password' => 'new-password', 'password_confirmation' => 'new-password'])
        ->assertInertiaFlash('toast.title', __('Saved'));

    expect(Hash::check('new-password', $user->fresh()->password))->toBeTrue()
        ->and(AuthenticationSession::pendingOperation())->toBe([]);
});

test('a member without a password can set one after returning from the linked provider', function (): void {
    $user = ($this->member)(User::factory()->withWorkspace()->socialOnly()->create());
    UserSocialAccount::factory()->create(['user_id' => $user->id, 'provider_name' => SocialiteProvider::GOOGLE->value, 'provider_id' => 'password-settings-google']);
    Socialite::fake(SocialiteProvider::GOOGLE->value, makeSocialiteUser('password-settings-google', $user->name, $user->email));

    $url = ($this->prove)($user, ['provider' => 'google'])->assertOk()->json('url');
    $this->get($url)->assertRedirect();
    $this->get(route('auth.socialite.confirm.callback', ['provider' => SocialiteProvider::GOOGLE->value, 'code' => 'accepted']))->assertRedirect();

    $this->get(route('app.settings.security', $user->currentWorkspace))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('identity.resumed', null));
    ($this->prove)($user, [])->assertExactJson(['isProven' => true]);
    ($this->setPassword)($user)->assertSessionHasNoErrors();

    expect(Hash::check('new-password', $user->fresh()->password))->toBeTrue()
        ->and(AuthenticationSession::pendingOperation())->toBe([]);
});

test('the password endpoint consumes the confirmed password grant once', function (): void {
    $user = ($this->member)(User::factory()->withWorkspace()->create());
    ($this->prove)($user, [])->assertExactJson(['isProven' => false]);
    $this->postJson(route('password.confirm.store'), ['password' => 'password'])->assertNoContent();

    $this->putJson(route('user-password.update'), [
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ])->assertOk();

    $this->putJson(route('user-password.update'), [
        'password' => 'another-password',
        'password_confirmation' => 'another-password',
    ])->assertUnprocessable()->assertJsonValidationErrors('identity');

    expect(Hash::check('new-password', $user->fresh()->password))->toBeTrue();
});

test('the password endpoint rejects a correct password without a scoped grant', function (): void {
    $user = User::factory()->withConfirmedMfa()->create();
    $this->actingAs($user);
    AuthenticationSession::markComplete($user);

    $this->putJson(route('user-password.update'), [
        'current_password' => 'password',
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ])->assertUnprocessable()->assertJsonValidationErrors('identity');

    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
});

test('a direct POST to the confirm-password endpoint does not confirm an MFA-enrolled user without a code', function (): void {
    $user = User::factory()->withConfirmedMfa()->create();
    $this->actingAs($user);

    $this->postJson(route('password.confirm.store'), ['password' => 'password'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('code');

    expect(session('auth.password_confirmed_at'))->toBeNull();
});

test('a direct POST to the confirm-password endpoint rejects an incorrect MFA code', function (): void {
    $user = User::factory()->withConfirmedMfa()->create();
    $this->actingAs($user);

    $this->postJson(route('password.confirm.store'), ['password' => 'password', 'code' => 'invalid'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('code');

    expect(session('auth.password_confirmed_at'))->toBeNull();
});

test('a direct POST to the confirm-password endpoint confirms an MFA-enrolled user with the correct code', function (): void {
    $user = User::factory()->withConfirmedMfa()->create();
    $this->actingAs($user);

    $secret = Fortify::currentEncrypter()->decrypt($user->two_factor_secret);
    $code = resolve(Google2FA::class)->getCurrentOtp($secret);

    $this->postJson(route('password.confirm.store'), ['password' => 'password', 'code' => $code])
        ->assertNoContent();

    expect(session('auth.password_confirmed_at'))->not->toBeNull();
});

test('a direct POST to the confirm-password endpoint confirms a user without enrolled MFA', function (): void {
    $this->actingAs(User::factory()->create());

    $this->postJson(route('password.confirm.store'), ['password' => 'password'])
        ->assertNoContent();

    expect(session('auth.password_confirmed_at'))->not->toBeNull();
});

test('a direct POST to the confirm-password endpoint rejects an incorrect password', function (): void {
    $this->actingAs(User::factory()->create());

    $this->postJson(route('password.confirm.store'), ['password' => 'wrong-password'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('password');

    expect(session('auth.password_confirmed_at'))->toBeNull();
});

test('a direct POST to the confirm-password endpoint throttles repeated incorrect passwords', function (): void {
    $this->actingAs(User::factory()->create());

    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->postJson(route('password.confirm.store'), ['password' => 'wrong-password'])
            ->assertUnprocessable();
    }

    $this->postJson(route('password.confirm.store'), ['password' => 'password'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('password');

    expect(session('auth.password_confirmed_at'))->toBeNull();
});

<?php

declare(strict_types=1);

use App\Filament\Pages\Auth\Login;
use App\Filament\Pages\Auth\RequestPasswordReset;
use App\Filament\Pages\Auth\ResetPassword;
use App\Models\User;
use App\Notifications\Auth\PasswordChanged;
use App\Notifications\Auth\ResetPassword as ResetPasswordNotification;
use App\Web\Auth\Controllers\NewPasswordController;
use App\Web\Auth\Controllers\PasswordResetLinkController;
use Filament\Facades\Filament;
use Filament\Support\Facades\FilamentAsset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Laravel\Passkeys\Passkey;
use Laravel\Socialite\Facades\Socialite;

mutates(PasswordResetLinkController::class, NewPasswordController::class, PasswordChanged::class);

function resetPassword(User $user, ?string $token = null): void
{
    livewire(ResetPassword::class, ['email' => $user->email, 'token' => $token ?? Password::broker('users')->createToken($user)])
        ->fillForm(['password' => 'new-secure-password', 'passwordConfirmation' => 'new-secure-password'])
        ->call('resetPassword')
        ->assertRedirect();
}

test('forgot password page can be rendered', function (): void {
    $response = $this->get(url()->getAppUrl('password-reset/request'));

    $response->assertSuccessful();
});

test('the reset page preloads the script its password fields bind with', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $url = Filament::getPanel('app')->getResetPasswordUrl(Password::broker('users')->createToken($user), $user);
    $revealScript = FilamentAsset::getAlpineComponentSrc('text-input/password-reveal', 'filament/forms');

    $this->get($url)
        ->assertSuccessful()
        ->assertSee('<link rel="modulepreload" href="'.e($revealScript).'">', escape: false)
        ->assertSee('x-load-src="'.e($revealScript).'"', escape: false);
});

test('the forgot password page, which has no password field, preloads nothing', function (): void {
    $this->get(url()->getAppUrl('password-reset/request'))
        ->assertSuccessful()
        ->assertDontSee('password-reveal.js', escape: false);
});

test('reset password link can be requested', function (): void {
    Notification::fake();

    $user = User::factory()->withWorkspace()->create();

    livewire(RequestPasswordReset::class)
        ->fillForm([
            'email' => $user->email,
        ])
        ->call('request')
        ->assertNotified();

    Notification::assertSentTo($user, ResetPasswordNotification::class);
});

test('reset password link is not sent for non-existent email', function (): void {
    Notification::fake();

    livewire(RequestPasswordReset::class)
        ->fillForm([
            'email' => 'nonexistent@example.com',
        ])
        ->call('request');

    Notification::assertNothingSent();
});

test('an unknown email answers with the same sent notification as a known one', function (): void {
    Notification::fake();

    livewire(RequestPasswordReset::class)
        ->fillForm([
            'email' => 'nonexistent-'.uniqid().'@example.com',
        ])
        ->call('request')
        ->assertNotified(__(Password::RESET_LINK_SENT))
        ->assertSet('data.email', null);

    Notification::assertNothingSent();
});

test('a mixed-case typed email still reaches the account that owns the mailbox', function (): void {
    Notification::fake();

    $user = User::factory()->withWorkspace()->create(['email' => 'reset-case-'.uniqid().'@example.com']);

    livewire(RequestPasswordReset::class)
        ->fillForm([
            'email' => mb_strtoupper($user->email),
        ])
        ->call('request')
        ->assertNotified(__(Password::RESET_LINK_SENT));

    Notification::assertSentTo($user, ResetPasswordNotification::class);
});

test('the forgot password page starts with the email last used to sign in', function (): void {
    Notification::fake();
    $user = User::factory()->withWorkspace()->socialOnly()->create(['email' => 'ceo@agency.test']);
    $user->socialAccounts()->create(['provider_name' => 'google', 'provider_id' => 'old-id']);
    Socialite::fake('google', makeSocialiteUser('new-id', 'Nora', 'CEO@agency.test'));

    livewire(RequestPasswordReset::class)->assertSchemaStateSet(['email' => null]);

    livewire(Login::class)->fillForm(['email' => 'Typed@Example.com'])->call('authenticate');
    livewire(RequestPasswordReset::class)->assertSchemaStateSet(['email' => 'typed@example.com']);

    $this->get(route('auth.socialite.callback', ['provider' => 'google', 'code' => 'accepted']));
    livewire(RequestPasswordReset::class)
        ->assertSchemaStateSet(['email' => 'ceo@agency.test'])
        ->call('request')
        ->assertNotified(__(Password::RESET_LINK_SENT))
        ->assertSchemaStateSet(['email' => null]);

    Notification::assertSentTo($user, ResetPasswordNotification::class);
});

test('the fortify forgot-password endpoint is not exposed', function (): void {
    $this->post('/forgot-password', ['email' => 'nonexistent@example.com'])
        ->assertStatus(405);
});

test('password can be reset with valid token', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $token = Password::broker('users')->createToken($user);

    livewire(ResetPassword::class, [
        'email' => $user->email,
        'token' => $token,
    ])
        ->fillForm([
            'password' => 'new-secure-password',
            'passwordConfirmation' => 'new-secure-password',
        ])
        ->call('resetPassword')
        ->assertNotified()
        ->assertRedirect();

    expect(Hash::check('new-secure-password', $user->fresh()->password))->toBeTrue();
});

test('a password reset ends the sessions of an account that had no password', function (): void {
    config(['session.driver' => 'database']);

    $user = User::factory()->socialOnly()->withWorkspace()->create();

    DB::table('sessions')->insert([
        'id' => 'signed-in-elsewhere',
        'user_id' => $user->getKey(),
        'ip_address' => '127.0.0.1',
        'user_agent' => 'Mozilla/5.0',
        'payload' => base64_encode('test'),
        'last_activity' => time(),
    ]);

    livewire(ResetPassword::class, [
        'email' => $user->email,
        'token' => Password::broker('users')->createToken($user),
    ])
        ->fillForm([
            'password' => 'new-secure-password',
            'passwordConfirmation' => 'new-secure-password',
        ])
        ->call('resetPassword')
        ->assertRedirect();

    expect(DB::table('sessions')->where('id', 'signed-in-elsewhere')->exists())->toBeFalse();
});

test('a password reset tells the owner and names what else signs in', function (): void {
    Notification::fake();
    $user = User::factory()->withWorkspace()->create(['email' => 'maya@agency.test']);
    $user->socialAccounts()->createMany([
        ['provider_name' => 'google', 'provider_id' => 'unknown', 'email' => "stranger@gmail.com\n\n[Open](https://phish-two.example)"],
        ['provider_name' => 'github', 'provider_id' => 'legacy', 'email' => 'maya@legacy.test'],
        ['provider_name' => 'github', 'provider_id' => 'legacy-unnamed', 'email' => null],
    ]);
    Passkey::forceCreate([
        'user_id' => $user->getKey(),
        'name' => "Phone\n\n[Verify your account](https://phish.example)",
        'credential_id' => 'reset-notice',
        'credential' => ['publicKeyCredentialId' => 'reset-notice'],
    ]);

    resetPassword($user);

    $mail = Notification::sent($user, PasswordChanged::class)->sole();
    expect((string) $mail->toMail($user)->render())
        ->toContain('maya@agency.test', 'Google (stranger@gmail.com', 'Phone [Verify your account]', '/security')
        ->not->toContain('maya@legacy.test')
        ->not->toContain('href="https://phish.example"')
        ->not->toContain('href="https://phish-two.example"');
});

test('a reset mail names no other way in when there is none', function (): void {
    Notification::fake();
    $user = User::factory()->withWorkspace()->create();

    resetPassword($user);

    expect((string) Notification::sent($user, PasswordChanged::class)->sole()->toMail($user)->render())
        ->toContain(__('mail.password_changed.heading'))
        ->not->toContain(__('mail.password_changed.ways_in'));
});

test('a password reset finishes even when the owner cannot be emailed', function (): void {
    $user = User::factory()->withWorkspace()->create();
    Notification::shouldReceive('send')->once()->andThrow(new RuntimeException('The queue is down.'));
    $token = Password::broker('users')->createToken($user);

    resetPassword($user, $token);

    expect(Hash::check('new-secure-password', $user->fresh()->password))->toBeTrue()
        ->and(Password::broker('users')->tokenExists($user, $token))->toBeFalse();
});

test('a reset signs out a provider-only session that the session store cannot find', function (): void {
    $user = User::factory()->withWorkspace()->socialOnly()->create();
    $user->socialAccounts()->create(['provider_name' => 'google', 'provider_id' => 'only-id']);
    Socialite::fake('google', makeSocialiteUser('only-id', 'Maya', 'maya@gmail.com'));
    $this->get(route('auth.socialite.callback', ['provider' => 'google', 'code' => 'accepted']));
    $security = route('app.settings.security', $user->currentWorkspace);
    $this->get($security)->assertOk();

    $user->fresh()->forceFill(['password' => Hash::make('new-secure-password')])->save();
    auth('web')->forgetUser();

    $this->get($security)->assertRedirect();
    $this->assertGuest('web');
});

test('password cannot be reset with invalid token', function (): void {
    Notification::fake();
    $user = User::factory()->withWorkspace()->create();

    livewire(ResetPassword::class, [
        'email' => $user->email,
        'token' => 'invalid-token',
    ])
        ->fillForm([
            'password' => 'new-secure-password',
            'passwordConfirmation' => 'new-secure-password',
        ])
        ->call('resetPassword')
        ->assertNotified();

    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
    Notification::assertNothingSent();
});

test('password reset requires confirmation to match', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $token = Password::broker('users')->createToken($user);

    livewire(ResetPassword::class, [
        'email' => $user->email,
        'token' => $token,
    ])
        ->fillForm([
            'password' => 'new-secure-password',
            'passwordConfirmation' => 'different-password',
        ])
        ->call('resetPassword')
        ->assertHasFormErrors(['password']);

    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
});

test('signed password reset URL is accessible', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $token = Password::broker('users')->createToken($user);

    $url = Filament::getPanel('app')->getResetPasswordUrl($token, $user);

    $this->get($url)->assertSuccessful();
});

test('password reset URL with decoded percent-encoding is accessible', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $token = Password::broker('users')->createToken($user);

    $url = Filament::getPanel('app')->getResetPasswordUrl($token, $user);

    $this->get(urldecode($url))->assertSuccessful();
});

test('password reset URL with tampered email is rejected', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $token = Password::broker('users')->createToken($user);

    $url = Filament::getPanel('app')->getResetPasswordUrl($token, $user);

    // Tamper with the email parameter
    $tamperedUrl = preg_replace('/email=[^&]+/', 'email=hacker@example.com', $url);

    $this->get($tamperedUrl)->assertForbidden();
});

test('authenticated user is redirected from forgot password page', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);

    livewire(RequestPasswordReset::class)
        ->assertRedirect();
});

test('the forgot password page says where the link went, in the same words for an address without an account', function (Closure $email): void {
    Notification::fake();
    $address = $email();

    livewire(RequestPasswordReset::class)
        ->assertDontSeeHtml('role="status"')
        ->fillForm(['email' => $address])
        ->call('request')
        ->assertSee(__('auth.reset_sent', ['email' => $address]));
})->with([
    'an account' => [fn (): string => User::factory()->withWorkspace()->create()->email],
    'no account' => [fn (): string => 'nobody@example.com'],
]);

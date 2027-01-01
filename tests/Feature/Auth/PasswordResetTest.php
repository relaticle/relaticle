<?php

declare(strict_types=1);

use App\Domain\Auth\Actions\ResetPassword;
use App\Domain\Auth\Actions\SendPasswordResetLink;
use App\Models\User;
use App\Notifications\Auth\PasswordChanged;
use App\Notifications\Auth\ResetPassword as ResetPasswordNotification;
use App\Web\Auth\Controllers\NewPasswordController;
use App\Web\Auth\Controllers\PasswordResetLinkController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Laravel\Passkeys\Passkey;
use Laravel\Socialite\Facades\Socialite;

mutates(PasswordResetLinkController::class, NewPasswordController::class, PasswordChanged::class, ResetPassword::class, SendPasswordResetLink::class);

function resetLinkFor(User $user, ?string $token = null): string
{
    return URL::signedRoute('app.password.reset', ['email' => $user->email, 'token' => $token ?? Password::broker('users')->createToken($user)]);
}

function resetPassword(User $user, ?string $token = null, string $again = 'new-secure-password'): TestResponse
{
    return test()->postJson(resetLinkFor($user, $token), ['password' => 'new-secure-password', 'password_confirmation' => $again]);
}

function requestResetLink(string $email): TestResponse
{
    return test()->postJson(route('app.password.request.store'), ['email' => $email])->assertOk();
}

test('forgot password page can be rendered', function (): void {
    $response = $this->get(url()->getAppUrl('password-reset/request'));

    $response->assertSuccessful();
});

test('a reset link reaches the account under any letter case, and the answer is the same without an account', function (): void {
    Notification::fake();
    $user = User::factory()->withWorkspace()->create(['email' => 'reset-case-'.uniqid().'@example.com']);

    $known = requestResetLink(mb_strtoupper($user->email))->json('notice');
    $unknown = requestResetLink('nonexistent-'.uniqid().'@example.com')->json('notice');

    expect($known)->toBe($unknown)
        ->and($known['title'])->toBe(__(Password::RESET_LINK_SENT));
    Notification::assertSentTo($user, ResetPasswordNotification::class);
    Notification::assertCount(1);
});

test('the forgot password page starts with the email last used to sign in', function (): void {
    Notification::fake();
    $user = User::factory()->withWorkspace()->socialOnly()->create(['email' => 'ceo@agency.test']);
    $user->socialAccounts()->create(['provider_name' => 'google', 'provider_id' => 'old-id']);
    Socialite::fake('google', makeSocialiteUser('new-id', 'Nora', 'CEO@agency.test'));
    $email = fn (): string => $this->get(route('app.password.request'))->inertiaProps('email');

    expect($email())->toBe('');
    $this->postJson(route('app.login.method'), ['email' => 'Typed@Example.com']);
    expect($email())->toBe('typed@example.com');

    $this->get(route('auth.socialite.callback', ['provider' => 'google', 'code' => 'accepted']));
    expect($email())->toBe('ceo@agency.test');
    requestResetLink('ceo@agency.test');

    Notification::assertSentTo($user, ResetPasswordNotification::class);
});

test('the fortify forgot-password endpoint is not exposed', function (): void {
    $this->post('/forgot-password', ['email' => 'nonexistent@example.com'])
        ->assertStatus(405);
});

test('password can be reset with valid token', function (): void {
    $user = User::factory()->withWorkspace()->create();

    resetPassword($user)->assertOk()->assertJsonPath('url', route('app.login'));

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

    resetPassword($user)->assertJsonPath('url', route('app.login'));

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

    resetPassword($user, 'invalid-token')->assertJsonPath('notice.title', __(Password::INVALID_TOKEN))->assertJsonMissingPath('url');

    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
    Notification::assertNothingSent();
});

test('password reset requires confirmation to match', function (): void {
    $user = User::factory()->withWorkspace()->create();

    resetPassword($user, again: 'different-password')->assertJsonValidationErrors('password');

    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
});

test('signed password reset URL is accessible', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $token = Password::broker('users')->createToken($user);

    $url = resetLinkFor($user, $token);

    $this->get($url)->assertSuccessful();
});

test('password reset URL with decoded percent-encoding is accessible', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $token = Password::broker('users')->createToken($user);

    $url = resetLinkFor($user, $token);

    $this->get(urldecode($url))->assertSuccessful();
});

test('password reset URL with tampered email is rejected', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $token = Password::broker('users')->createToken($user);

    $url = resetLinkFor($user, $token);

    // Tamper with the email parameter
    $tamperedUrl = preg_replace('/email=[^&]+/', 'email=hacker@example.com', $url);

    $this->get($tamperedUrl)->assertForbidden();
});

test('authenticated user is redirected from forgot password page', function (): void {
    $this->actingAs(User::factory()->withWorkspace()->create());

    $this->get(route('app.password.request'))->assertRedirect(route('app.entrance'));
});

test('the forgot password page says where the link went, in the same words for an address without an account', function (Closure $email): void {
    Notification::fake();
    $address = $email();

    expect(requestResetLink($address)->json('sent'))->toBe(__('auth.reset_sent', ['email' => $address]));
})->with([
    'an account' => [fn (): string => User::factory()->withWorkspace()->create()->email],
    'no account' => [fn (): string => 'nobody@example.com'],
]);

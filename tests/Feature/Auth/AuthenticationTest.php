<?php

declare(strict_types=1);

use App\Actions\Auth\AuthenticatePasskey;
use App\Actions\Auth\BeginAuthentication;
use App\Actions\Auth\CancelAuthentication;
use App\Actions\Auth\ConfirmIdentity;
use App\Actions\Auth\CreateAccount;
use App\Domain\Auth\Actions\DiscoverSignInMethod;
use App\Enums\WorkspaceRole;
use App\Features\SocialAuth;
use App\Http\Controllers\Auth\MfaChallengeController;
use App\Http\Controllers\Auth\PasskeyConfirmationController;
use App\Http\Controllers\Auth\PasskeySessionController;
use App\Http\Controllers\Auth\PasswordSessionController;
use App\Models\User;
use App\Models\UserSocialAccount;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Notifications\Auth\VerifyEmail;
use App\Support\Auth\AuthenticationSession;
use App\Support\Auth\IdentityConfirmation;
use App\Support\Auth\PasskeyChallenge;
use App\Web\Auth\Controllers\SignInController;
use App\Web\Auth\Controllers\SignInMethodController;
use App\Web\Auth\Controllers\SignUpController;
use App\Web\Auth\Controllers\TwoFactorChallengeController;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Laravel\Fortify\Fortify;
use Laravel\Passkeys\Events\PasskeyVerified;
use Laravel\Passkeys\Passkey;
use Laravel\Passkeys\Passkeys;
use Laravel\Pennant\Feature;
use Tests\Helpers\PasskeyAssertionFixture;

mutates(
    CancelAuthentication::class,
    SignInController::class,
    SignInMethodController::class,
    SignUpController::class,
    CreateAccount::class,
    DiscoverSignInMethod::class,
    TwoFactorChallengeController::class,
    PasswordSessionController::class,
    MfaChallengeController::class,
);
mutates(AuthenticatePasskey::class, BeginAuthentication::class, PasskeySessionController::class);
mutates(ConfirmIdentity::class, PasskeyConfirmationController::class, PasskeyChallenge::class);

function base64UrlEncodeForPasskeyTest(string $bytes): string
{
    return PasskeyAssertionFixture::base64Url($bytes);
}

/**
 * @return array{credentialId: string, storedCredential: array<string, mixed>, payload: array<string, mixed>}
 */
function buildRealPasskeyAssertion(string $rpId, string $origin, string $challenge, ?string $credentialId = null, bool $userVerified = true): array
{
    return PasskeyAssertionFixture::build($rpId, $origin, $challenge, $credentialId, $userVerified);
}

/** @param  array<string, mixed>  $assertion */
function storePasskeyAssertionFor(User $user, array $assertion): Passkey
{
    return Passkey::create([
        'user_id' => $user->id,
        'name' => 'Test',
        'credential_id' => base64UrlEncodeForPasskeyTest($assertion['credentialId']),
        'credential' => $assertion['storedCredential'],
    ]);
}

/** @param  array<string, mixed>  $olderCopy */
function saveOlderSessionCopy(array $olderCopy): void
{
    session()->flush();
    session()->put($olderCopy);
}

function socialOnlyAccountFor(string $provider): string
{
    $user = User::factory()->socialOnly()->create();
    UserSocialAccount::factory()->create(['user_id' => $user->id, 'provider_name' => $provider, 'provider_id' => "{$provider}-".uniqid()]);

    return $user->email;
}

beforeEach(function (): void {
    RateLimiter::clear('login-discover-ip:127.0.0.1');
    $this->ask = fn (string $email): TestResponse => $this->postJson(route('app.login.method'), ['email' => $email]);
    $this->signIn = fn (string $email, string $password = 'password'): TestResponse => $this->postJson(route('app.login.store'), ['email' => $email, 'password' => $password]);
    $this->signUp = fn (string $email): TestResponse => $this->postJson(route('app.register.store'), ['email' => $email, 'password' => 'Password123!']);
});

test('login screen can be rendered', function (): void {
    $response = $this->get(url()->getAppUrl('login'));

    $response->assertStatus(200);
});

test('a throttled MFA code returns to the challenge with the wait instead of a bare error page', function (): void {
    $user = User::factory()->withConfirmedMfa()->withWorkspace()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

    foreach (range(1, 5) as $attempt) {
        $this->post(route('two-factor.login.store'), ['code' => '000000']);
    }

    $this->post(route('two-factor.login.store'), ['code' => '000000'])
        ->assertRedirect(route('two-factor.login'));

    expect(session('errors')->first('code'))->toStartWith(Str::before(__('auth.throttle'), ':seconds'));
});

test('a throttled identity confirmation code returns to its form with the wait', function (): void {
    $user = User::factory()->withConfirmedMfa()->withWorkspace()->create();
    $this->actingAs($user);
    AuthenticationSession::markComplete($user);
    IdentityConfirmation::markMfaPending($user, null);

    foreach (range(1, 5) as $attempt) {
        $this->post(route('identity.confirm.mfa.store'), ['code' => '000000']);
    }

    $this->post(route('identity.confirm.mfa.store'), ['code' => '000000'])
        ->assertRedirect(route('identity.confirm.mfa'));

    expect(session('errors')->first('code'))->toStartWith(Str::before(__('auth.throttle'), ':seconds'));
});

test('a throttled password confirmation returns to its form with the wait', function (): void {
    $this->actingAs(User::factory()->withWorkspace()->create());

    foreach (range(1, 6) as $attempt) {
        $this->post(route('password.confirm.store'), ['password' => 'wrong']);
    }

    $this->post(route('password.confirm.store'), ['password' => 'password'])
        ->assertRedirect(route('password.confirm'));

    expect(session('errors')->first('password'))->toStartWith(Str::before(__('auth.throttle'), ':seconds'))
        ->and(session()->has('auth.password_confirmed_at'))->toBeFalse();
});

test('the Fortify password route completes login without MFA', function (): void {
    $user = User::factory()->withWorkspace()->create();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('app.home', $user->currentWorkspace));

    $this->assertAuthenticatedAs($user);
});

it('sets no remember-me cookie on password sign-in', function (): void {
    $user = User::factory()->withWorkspace()->create();

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
        'remember' => 'on',
    ])->assertRedirect(route('app.home', $user->currentWorkspace));

    $this->assertAuthenticatedAs($user);
    expect(collect($response->headers->getCookies())->map->getName()->filter(fn (string $name): bool => str_starts_with($name, 'remember_web_')))->toBeEmpty();
});

it('stamps the sign-in time when a password sign-in completes', function (): void {
    $this->travelTo('2026-11-13 10:00:00');
    $user = User::factory()->withWorkspace()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

    expect(session('auth.started_at'))->toBe(now()->getTimestamp());
});

it('ends a customer session 90 days after sign-in despite activity', function (): void {
    $this->travelTo('2026-11-13 10:00:00');
    $user = User::factory()->withWorkspace()->create();
    $dashboard = route('app.home', $user->currentWorkspace);

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

    $this->travelTo(now()->addDays(90)->subMinute());
    $this->get($dashboard)->assertOk();

    $this->travelTo(now()->addMinutes(2));
    $this->get($dashboard)->assertRedirect(route('app.login'));

    $this->assertGuest('web');
});

it('stamps a session that has no start time instead of ending it', function (): void {
    $this->travelTo('2026-11-13 10:00:00');
    $user = User::factory()->withWorkspace()->create();

    $this->actingAs($user)
        ->get(route('app.home', $user->currentWorkspace))
        ->assertOk();

    expect(session('auth.started_at'))->toBe(now()->getTimestamp());
});

it('keeps the sign-in time when a session is re-challenged after the second factor changes', function (): void {
    $this->travelTo('2026-11-13 10:00:00');
    $user = User::factory()->withConfirmedMfa()->withWorkspace()->create();
    $dashboard = route('app.home', $user->currentWorkspace);
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
    $this->post(route('two-factor.login.store'), ['recovery_code' => 'recovery-code-one']);
    $signedInAt = now()->getTimestamp();
    expect(session('auth.started_at'))->toBe($signedInAt);

    $this->travelTo(now()->addDays(80));
    $user->forceFill(['two_factor_secret' => Fortify::currentEncrypter()->encrypt('JBSWY3DPEHPK3PXQ')])->save();
    Auth::forgetGuards();
    $this->get($dashboard)->assertRedirect(route('two-factor.login'));
    $this->post(route('two-factor.login.store'), ['recovery_code' => 'recovery-code-two']);

    $this->assertAuthenticated('web');
    expect(session('auth.started_at'))->toBe($signedInAt);

    $this->travelTo(now()->addDays(10)->addMinute());
    $this->get($dashboard)->assertRedirect(route('app.login'));

    $this->assertGuest('web');
});

it('ignores an old remember-me cookie once the session is gone', function (): void {
    $user = User::factory()->withWorkspace()->create(['remember_token' => 'issued-before-the-change']);
    $recaller = Auth::guard('web')->getRecallerName();

    $this->withCookie($recaller, "{$user->getKey()}|issued-before-the-change|".$user->password)
        ->get(route('app.home', $user->currentWorkspace))
        ->assertRedirect(route('app.login'));

    $this->assertGuest('web');
});

test('a recovery code completes pending password MFA', function (): void {
    $user = User::factory()->withConfirmedMfa()->withWorkspace()->create();
    $dashboard = route('app.home', $user->currentWorkspace);

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('two-factor.login'));

    $this->assertGuest('web');
    $this->get($dashboard)->assertRedirect();

    $this->post(route('two-factor.login.store'), [
        'recovery_code' => 'recovery-code-one',
    ])->assertRedirect($dashboard);

    $this->assertAuthenticatedAs($user);
});

test('an invalid TOTP cannot complete pending password MFA', function (): void {
    $user = User::factory()->withConfirmedMfa()->create();

    $this->postJson(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertOk()->assertJson(['two_factor' => true]);

    $this->postJson(route('two-factor.login.store'), [
        'code' => 'invalid',
    ])->assertUnprocessable()->assertJsonValidationErrors('code');

    $this->assertGuest('web');
});

test('an expired pending context cannot complete password MFA', function (): void {
    $user = User::factory()->withConfirmedMfa()->create();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('two-factor.login'));

    $pending = session('auth.pending');
    $pending['expires_at'] = now()->subSecond()->getTimestamp();
    session()->put('auth.pending', $pending);

    $this->post(route('two-factor.login.store'), [
        'recovery_code' => 'recovery-code-one',
    ])->assertSessionHasErrors('recovery_code');

    $this->assertGuest('web');
});

test('a used recovery code cannot complete another password MFA challenge', function (): void {
    $user = User::factory()->withConfirmedMfa()->create();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);
    $this->post(route('two-factor.login.store'), [
        'recovery_code' => 'recovery-code-one',
    ]);
    $this->post(route('logout'));

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);
    $this->post(route('two-factor.login.store'), [
        'recovery_code' => 'recovery-code-one',
    ])->assertSessionHasErrors('recovery_code');

    $this->assertGuest('web');
});

test('the passkey login endpoint is rate limited', function (): void {
    $lastStatus = 200;

    foreach (range(1, 40) as $ignored) {
        $lastStatus = $this->postJson('/passkeys/login', [])->getStatusCode();

        if ($lastStatus === 429) {
            break;
        }
    }

    expect($lastStatus)->toBe(429);
});

test('the passkey confirmation endpoint is rate limited', function (): void {
    $this->actingAs(User::factory()->create());

    $lastStatus = 200;

    foreach (range(1, 40) as $ignored) {
        $lastStatus = $this->postJson('/passkeys/confirm', [])->getStatusCode();

        if ($lastStatus === 429) {
            break;
        }
    }

    expect($lastStatus)->toBe(429);
});

test('passkey login is allowed for active users', function (): void {
    $user = User::factory()->create();
    $passkey = Passkey::create([
        'user_id' => $user->id,
        'name' => 'Test',
        'credential_id' => 'authorize-active-'.uniqid(),
        'credential' => [],
    ]);

    expect(Passkeys::allowsLogin(Request::create('/passkeys/login', 'POST'), $passkey))->toBeTrue();
});

test('passkey login is allowed for users scheduled for deletion so they reach the cancellation interstitial', function (): void {
    $user = User::factory()->create([
        'scheduled_deletion_at' => now()->subDay(),
    ]);
    $passkey = Passkey::create([
        'user_id' => $user->id,
        'name' => 'Test',
        'credential_id' => 'authorize-scheduled-'.uniqid(),
        'credential' => [],
    ]);

    expect(Passkeys::allowsLogin(Request::create('/passkeys/login', 'POST'), $passkey))->toBeTrue();
});

test('a well-formed passkey assertion completes login through the installed verifier', function (): void {
    $user = User::factory()->withWorkspace()->create();

    $options = $this->getJson(route('passkey.login-options'))->json('options');
    $challenge = base64_decode(strtr((string) $options['challenge'], '-_', '+/'), true);

    $assertion = buildRealPasskeyAssertion((string) $options['rpId'], config('fortify.passkeys.allowed_origins')[0], (string) $challenge);
    storePasskeyAssertionFor($user, $assertion);

    $response = $this->postJson(route('passkey.login'), [...$assertion['payload'], 'remember' => true])
        ->assertOk()
        ->assertJson(['redirect' => route('app.home', $user->currentWorkspace)]);

    $this->assertAuthenticatedAs($user);
    $response->assertCookieMissing(Auth::guard('web')->getRecallerName());
});

test('a verified passkey satisfies enrolled MFA at login', function (): void {
    $user = User::factory()->withWorkspace()->withConfirmedMfa()->create();

    $options = $this->getJson(route('passkey.login-options'))->json('options');
    $challenge = base64_decode(strtr((string) $options['challenge'], '-_', '+/'), true);

    $assertion = buildRealPasskeyAssertion((string) $options['rpId'], config('fortify.passkeys.allowed_origins')[0], (string) $challenge);
    storePasskeyAssertionFor($user, $assertion);

    $this->postJson(route('passkey.login'), $assertion['payload'])
        ->assertOk()
        ->assertJson(['redirect' => route('app.home', $user->currentWorkspace)])
        ->assertSessionMissing('auth.pending');

    $this->assertAuthenticatedAs($user);
    expect(AuthenticationSession::completeFor($user))->toBeTrue();
});

test('a malformed passkey signature is rejected without authenticating', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $options = $this->getJson(route('passkey.login-options'))->json('options');
    $challenge = base64_decode(strtr((string) $options['challenge'], '-_', '+/'), true);
    $assertion = buildRealPasskeyAssertion((string) $options['rpId'], config('fortify.passkeys.allowed_origins')[0], (string) $challenge);
    $passkey = storePasskeyAssertionFor($user, $assertion);
    $assertion['payload']['credential']['response']['signature'] = base64UrlEncodeForPasskeyTest(str_repeat("\0", 64));

    $this->postJson(route('passkey.login'), $assertion['payload'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['credential']);

    $this->assertGuest();
    expect($passkey->refresh()->last_used_at)->toBeNull();
});

test('a malformed passkey signature cannot prove a sensitive operation', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);
    AuthenticationSession::startOperation($user, 'set_password', null);
    $options = $this->getJson(route('passkey.confirm-options'))->json('options');
    $challenge = base64_decode(strtr((string) $options['challenge'], '-_', '+/'), true);
    $assertion = buildRealPasskeyAssertion((string) $options['rpId'], config('fortify.passkeys.allowed_origins')[0], (string) $challenge);
    $passkey = storePasskeyAssertionFor($user, $assertion);
    $assertion['payload']['credential']['response']['signature'] = base64UrlEncodeForPasskeyTest(str_repeat("\0", 64));

    $this->postJson(route('passkey.confirm'), $assertion['payload'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['credential']);

    expect(AuthenticationSession::pendingOperation()['proven'])->toBeFalse()
        ->and($passkey->refresh()->last_used_at)->toBeNull();
});

test('a passkey without user verification cannot satisfy MFA at login', function (): void {
    $user = User::factory()->withConfirmedMfa()->create();
    $options = $this->getJson(route('passkey.login-options'))->json('options');
    $challenge = base64_decode(strtr((string) $options['challenge'], '-_', '+/'), true);
    $assertion = buildRealPasskeyAssertion((string) $options['rpId'], config('fortify.passkeys.allowed_origins')[0], (string) $challenge, userVerified: false);
    storePasskeyAssertionFor($user, $assertion);

    $this->postJson(route('passkey.login'), $assertion['payload'])->assertUnprocessable();

    $this->assertGuest('web');
});

test('password login still requires MFA when a passkey is registered', function (): void {
    $user = User::factory()->withConfirmedMfa()->create();
    storePasskeyAssertionFor($user, buildRealPasskeyAssertion('relaticle.test', config('fortify.passkeys.allowed_origins')[0], 'registration-challenge'));

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('two-factor.login'));

    $this->assertGuest('web');
});

test('a passkey assertion with the wrong origin fails at the real verifier', function (): void {
    $user = User::factory()->create();

    $options = $this->getJson(route('passkey.login-options'))->json('options');
    $challenge = base64_decode(strtr((string) $options['challenge'], '-_', '+/'), true);

    $assertion = buildRealPasskeyAssertion((string) $options['rpId'], 'https://evil.example', (string) $challenge);
    storePasskeyAssertionFor($user, $assertion);

    $this->postJson(route('passkey.login'), $assertion['payload'])->assertUnprocessable();

    $this->assertGuest('web');
});

test('a passkey assertion with a credential id nobody registered fails at the real verifier', function (): void {
    $options = $this->getJson(route('passkey.login-options'))->json('options');
    $challenge = base64_decode(strtr((string) $options['challenge'], '-_', '+/'), true);

    $assertion = buildRealPasskeyAssertion((string) $options['rpId'], config('fortify.passkeys.allowed_origins')[0], (string) $challenge);

    $this->postJson(route('passkey.login'), $assertion['payload'])->assertUnprocessable();

    $this->assertGuest('web');
});

test('a passkey revoked after options were issued fails at the real verifier', function (): void {
    $user = User::factory()->create();

    $options = $this->getJson(route('passkey.login-options'))->json('options');
    $challenge = base64_decode(strtr((string) $options['challenge'], '-_', '+/'), true);

    $assertion = buildRealPasskeyAssertion((string) $options['rpId'], config('fortify.passkeys.allowed_origins')[0], (string) $challenge);
    $passkey = storePasskeyAssertionFor($user, $assertion);
    $passkey->delete();

    $this->postJson(route('passkey.login'), $assertion['payload'])->assertUnprocessable();

    $this->assertGuest('web');
});

test('the passkey login endpoint rejects a submission with no prior options request', function (): void {
    $assertion = buildRealPasskeyAssertion('relaticle.test', config('fortify.passkeys.allowed_origins')[0], 'placeholder-challenge');

    $this->postJson(route('passkey.login'), $assertion['payload'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['credential']);

    $this->assertGuest('web');
});

test('a passkey signs in when an overlapping request saves an older copy of the session', function (): void {
    config()->set('session.lifetime', '120');
    $user = User::factory()->withWorkspace()->create();
    $this->startSession();
    $olderCopy = session()->all();

    $options = $this->getJson(route('passkey.login-options'))->json('options');
    $challenge = base64_decode(strtr((string) $options['challenge'], '-_', '+/'), true);
    $assertion = buildRealPasskeyAssertion((string) $options['rpId'], config('fortify.passkeys.allowed_origins')[0], (string) $challenge);
    storePasskeyAssertionFor($user, $assertion);
    saveOlderSessionCopy($olderCopy);

    $this->postJson(route('passkey.login'), $assertion['payload'])->assertOk();

    $this->assertAuthenticatedAs($user);
});

test('a passkey confirms identity when an overlapping request saves an older copy of the session', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);
    $this->startSession();
    $olderCopy = session()->all();

    $options = $this->getJson(route('passkey.confirm-options'))->json('options');
    $challenge = base64_decode(strtr((string) $options['challenge'], '-_', '+/'), true);
    $assertion = buildRealPasskeyAssertion((string) $options['rpId'], config('fortify.passkeys.allowed_origins')[0], (string) $challenge);
    storePasskeyAssertionFor($user, $assertion);
    saveOlderSessionCopy($olderCopy);

    $this->postJson(route('passkey.confirm'), $assertion['payload'])
        ->assertOk()
        ->assertJson(['confirmed' => true]);
});

test('a passkey answer cannot sign in from another session', function (): void {
    $user = User::factory()->withWorkspace()->create();

    $options = $this->getJson(route('passkey.login-options'))->json('options');
    $challenge = base64_decode(strtr((string) $options['challenge'], '-_', '+/'), true);
    $assertion = buildRealPasskeyAssertion((string) $options['rpId'], config('fortify.passkeys.allowed_origins')[0], (string) $challenge);
    storePasskeyAssertionFor($user, $assertion);
    session()->invalidate();

    $this->postJson(route('passkey.login'), $assertion['payload'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['credential']);

    $this->assertGuest('web');
});

test('a passkey answer confirms identity only once', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);

    $options = $this->getJson(route('passkey.confirm-options'))->json('options');
    $challenge = base64_decode(strtr((string) $options['challenge'], '-_', '+/'), true);
    $assertion = buildRealPasskeyAssertion((string) $options['rpId'], config('fortify.passkeys.allowed_origins')[0], (string) $challenge);
    storePasskeyAssertionFor($user, $assertion);

    $this->postJson(route('passkey.confirm'), $assertion['payload'])->assertOk();
    $this->postJson(route('passkey.confirm'), $assertion['payload'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['credential']);
});

test('a well-formed passkey assertion confirms identity through the installed verifier', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);

    $options = $this->getJson(route('passkey.confirm-options'))->json('options');
    $challenge = base64_decode(strtr((string) $options['challenge'], '-_', '+/'), true);

    $assertion = buildRealPasskeyAssertion((string) $options['rpId'], config('fortify.passkeys.allowed_origins')[0], (string) $challenge);
    storePasskeyAssertionFor($user, $assertion);

    $this->postJson(route('passkey.confirm'), $assertion['payload'])
        ->assertOk()
        ->assertJson(['confirmed' => true]);

    expect(session('auth.password_confirmed_at'))->not->toBeNull();
});

test('a verified passkey satisfies enrolled MFA for a sensitive operation', function (): void {
    $user = User::factory()->withWorkspace()->withConfirmedMfa()->create();
    $this->actingAs($user);
    AuthenticationSession::markComplete($user);
    AuthenticationSession::startOperation($user, 'manage_mfa', null);

    $options = $this->getJson(route('passkey.confirm-options'))->json('options');
    $challenge = base64_decode(strtr((string) $options['challenge'], '-_', '+/'), true);

    $assertion = buildRealPasskeyAssertion((string) $options['rpId'], config('fortify.passkeys.allowed_origins')[0], (string) $challenge);
    storePasskeyAssertionFor($user, $assertion);

    $this->postJson(route('passkey.confirm'), $assertion['payload'])
        ->assertOk()
        ->assertJson(['confirmed' => true])
        ->assertSessionHas('auth.password_confirmed_at');

    expect(AuthenticationSession::pendingOperation()['proven'])->toBeTrue();
    expect(IdentityConfirmation::mfaPendingFor($user))->toBeFalse();
});

test('a passkey without user verification cannot confirm a sensitive operation', function (): void {
    $user = User::factory()->withWorkspace()->withConfirmedMfa()->create();
    $this->actingAs($user);
    AuthenticationSession::markComplete($user);
    AuthenticationSession::startOperation($user, 'manage_mfa', null);
    $options = $this->getJson(route('passkey.confirm-options'))->json('options');
    $challenge = base64_decode(strtr((string) $options['challenge'], '-_', '+/'), true);
    $assertion = buildRealPasskeyAssertion((string) $options['rpId'], config('fortify.passkeys.allowed_origins')[0], (string) $challenge, userVerified: false);
    storePasskeyAssertionFor($user, $assertion);

    $this->postJson(route('passkey.confirm'), $assertion['payload'])
        ->assertUnprocessable()
        ->assertSessionMissing('auth.password_confirmed_at');

    expect(AuthenticationSession::pendingOperation()['proven'])->toBeFalse();
});

test('a passkey confirmation rejects a credential registered to a different user', function (): void {
    $owner = User::factory()->withWorkspace()->create();
    $confirmingUser = User::factory()->withWorkspace()->create();
    $this->actingAs($confirmingUser);

    $options = $this->getJson(route('passkey.confirm-options'))->json('options');
    $challenge = base64_decode(strtr((string) $options['challenge'], '-_', '+/'), true);

    $assertion = buildRealPasskeyAssertion((string) $options['rpId'], config('fortify.passkeys.allowed_origins')[0], (string) $challenge);
    storePasskeyAssertionFor($owner, $assertion);

    $this->postJson(route('passkey.confirm'), $assertion['payload'])
        ->assertUnprocessable();

    expect(session('auth.password_confirmed_at'))->toBeNull();
    $this->assertAuthenticatedAs($confirmingUser);
});

test('password confirmation still requires MFA when a passkey is registered', function (): void {
    $user = User::factory()->withWorkspace()->withConfirmedMfa()->create();
    storePasskeyAssertionFor($user, buildRealPasskeyAssertion('relaticle.test', config('fortify.passkeys.allowed_origins')[0], 'registration-challenge'));
    $this->actingAs($user);
    AuthenticationSession::markComplete($user);
    AuthenticationSession::startOperation($user, 'manage_mfa', null);

    $this->post(route('password.confirm.store'), ['password' => 'password'])
        ->assertRedirect(route('identity.confirm.mfa'))
        ->assertSessionMissing('auth.password_confirmed_at');

    expect(AuthenticationSession::pendingOperation()['proven'])->toBeFalse();
});

test('a passkey revoked after verification cannot complete authentication', function (): void {
    $user = User::factory()->withConfirmedMfa()->create();
    $options = $this->getJson(route('passkey.login-options'))->json('options');
    $challenge = base64_decode(strtr((string) $options['challenge'], '-_', '+/'), true);
    $assertion = buildRealPasskeyAssertion((string) $options['rpId'], config('fortify.passkeys.allowed_origins')[0], (string) $challenge);
    storePasskeyAssertionFor($user, $assertion);
    Event::listen(PasskeyVerified::class, function (PasskeyVerified $event): void {
        $event->passkey->delete();
    });

    $this->postJson(route('passkey.login'), $assertion['payload'])->assertUnprocessable();

    $this->assertGuest('web');
});

test('a scheduled-deletion user with enrolled MFA must complete the challenge before reaching the cancellation interstitial', function (): void {
    $user = User::factory()->withConfirmedMfa()->create([
        'scheduled_deletion_at' => now()->subDay(),
    ]);

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('two-factor.login'));

    $this->assertGuest('web');

    $this->post(route('two-factor.login.store'), [
        'recovery_code' => 'recovery-code-one',
    ])->assertRedirect();

    $this->assertAuthenticatedAs($user);

    $this->get(route('app.entrance'))
        ->assertRedirect(route('app.scheduled-deletion'));
});

test('a restored session with unproved MFA cannot reach the scheduled-deletion interstitial directly', function (): void {
    $user = User::factory()->withConfirmedMfa()->create([
        'scheduled_deletion_at' => now()->subDay(),
    ]);
    $this->actingAs($user);

    $this->get(route('app.scheduled-deletion'))
        ->assertRedirect(route('two-factor.login'));

    $this->assertGuest('web');
});

test('a restored session with unproved MFA cannot write through the timezone endpoint', function (): void {
    $user = User::factory()->withConfirmedMfa()->create();
    $this->actingAs($user);

    $this->post(route('app.timezone'), ['timezone' => 'Europe/Paris'])
        ->assertRedirect(route('two-factor.login'));

    $this->assertGuest('web');
    expect($user->fresh()->timezone)->not->toBe('Europe/Paris');
});

test('login page renders the google button and no passkey button', function (): void {
    $response = $this->get(url()->getAppUrl('login'));

    $response->assertSee(__('auth.login.continue_with', ['provider' => 'Google']));
    $response->assertDontSee('Sign in with a passkey');
});

test('microsoft button renders only when configured', function (): void {
    config(['services.microsoft.client_id' => null]);
    $this->get(url()->getAppUrl('login'))->assertDontSee('Microsoft');

    config(['services.microsoft.client_id' => 'test-client']);
    $this->get(url()->getAppUrl('login'))->assertSee('Microsoft');
});

test('the remember me checkbox no longer renders on the login page', function (): void {
    $this->get(url()->getAppUrl('login'))
        ->assertDontSee(__('filament-panels::auth/pages/login.form.remember.label'));
});

test('switching accounts cancels pending MFA without authenticating', function (): void {
    $user = User::factory()->withWorkspace()->withConfirmedMfa()->create();
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

    $this->post(route('two-factor.cancel'))
        ->assertRedirect(route('login'))
        ->assertSessionMissing('auth.pending')
        ->assertSessionMissing('login.id');

    $this->assertGuest();
    $this->get(route('two-factor.login'))->assertRedirect(route('login'));
    $this->postJson(route('two-factor.login.store'), ['recovery_code' => 'recovery-code-one'])
        ->assertUnprocessable();
    expect($user->fresh()->recoveryCodes())->toContain('recovery-code-one');
});

test('expired sign-in MFA shows a way to start again', function (): void {
    $user = User::factory()->withWorkspace()->withConfirmedMfa()->create();
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
    $this->travel(11)->minutes();

    $this->get(route('two-factor.login'))
        ->assertSee(__('auth.mfa.expired'))
        ->assertSee(__('auth.mfa.restart'))
        ->assertDontSee('autocomplete="one-time-code"', false);
});

it('seeds a missing language from Accept-Language once on login', function (): void {
    $user = User::factory()->create(['locale' => null]);
    $kept = User::factory()->create(['locale' => 'de']);

    request()->headers->set('Accept-Language', 'fr-FR,fr;q=0.9');

    Auth::login($user);
    Auth::login($kept);

    expect($user->fresh()->locale)->toBe('fr')
        ->and($kept->fresh()->locale)->toBe('de');
});

it('leaves the language empty on login when the header names no listed language', function (): void {
    $user = User::factory()->create(['locale' => null]);

    request()->headers->set('Accept-Language', 'pt-BR,pt;q=0.9');

    Auth::login($user);

    expect($user->fresh()->locale)->toBeNull();
});

it('shows the legal links that are configured, and none that are not', function (): void {
    config()->set('relaticle.legal', ['privacy_url' => null, 'terms_url' => null, 'contact_url' => null]);

    expect($this->get(route('app.login'))->inertiaProps('shell'))
        ->terms->toBeNull()
        ->links->toBe([])
        ->copyright->toBe(__('auth.footer.copyright', ['year' => now()->year]));

    config()->set('relaticle.legal', [
        'privacy_url' => 'https://legal.example.test/privacy',
        'terms_url' => 'https://legal.example.test/terms',
        'contact_url' => 'https://legal.example.test/contact',
    ]);

    expect($this->get(route('app.login'))->inertiaProps('shell'))
        ->terms->url->toBe('https://legal.example.test/terms')
        ->links->toBe([
            ['label' => __('auth.footer.privacy_policy'), 'url' => 'https://legal.example.test/privacy'],
            ['label' => __('auth.footer.support'), 'url' => 'https://legal.example.test/contact'],
        ]);
});

it('signs in with a password to the own workspace and stores no remember token', function (): void {
    $user = User::factory()->withWorkspace()->create(['remember_token' => null]);
    ($this->ask)($user->email);

    ($this->signIn)($user->email)->assertOk()->assertJsonPath('url', route('app.home', $user->currentWorkspace));

    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->remember_token)->toBeNull()
        ->and(collect(Cookie::getQueuedCookies())->map->getName())->not->toContain(Auth::guard('web')->getRecallerName());
});

it('waits for the second factor and then returns to the page that was asked for', function (Closure $wanted): void {
    $user = User::factory()->withConfirmedMfa()->withWorkspace()->create();
    $url = $wanted($user);
    $this->get($url)->assertRedirect();
    ($this->ask)($user->email);

    ($this->signIn)($user->email)->assertJsonPath('url', route('two-factor.login'));
    $this->assertGuest('web');
    expect(session('auth.pending.user_id'))->toBe($user->id);

    $this->post(route('two-factor.login.store'), ['recovery_code' => 'recovery-code-one'])->assertRedirect($url);
    $this->assertAuthenticatedAs($user);
})->with([
    'a page of the workspace' => [fn (User $user): string => route('app.companies.index', $user->currentWorkspace)],
    'an invitation' => [function (User $user): string {
        $invitation = WorkspaceInvitation::factory()->create(['email' => $user->email]);
        $token = $invitation->issueToken();
        $invitation->save();

        return route('workspace-invitations.token.accept', ['token' => $token]);
    }],
]);

it('never leaves for another site after a password sign-in', function (): void {
    $user = User::factory()->create();
    session()->put('url.intended', 'https://untrusted.example/collect');
    ($this->ask)($user->email);

    ($this->signIn)($user->email)->assertJsonPath('url', route('app.entrance'));
    $this->assertAuthenticatedAs($user);
});

it('answers a write from a capped session as an expired session', function (): void {
    $this->travelTo('2026-11-13 10:00:00');
    $user = User::factory()->withWorkspace()->create(['name' => 'Kept Name']);
    $this->actingAs($user)->get(route('app.home', $user->currentWorkspace))->assertOk();
    $this->travelTo(now()->addDays(90)->addMinute());

    $this->putJson(route('app.frame.account.profile.update', $user->currentWorkspace), ['name' => 'Changed'])->assertStatus(419);

    $this->assertGuest('web');
    expect(session()->has('auth.started_at'))->toBeFalse()
        ->and($user->fresh()->name)->toBe('Kept Name');
});

it('asks for the app code first and for a recovery code on request', function (): void {
    $user = User::factory()->withConfirmedMfa()->withWorkspace()->create();
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('two-factor.login'));

    $this->get(route('two-factor.login'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('Steps/CodeChallenge')
        ->where('asksRecoveryCode', false)
        ->where('action', route('two-factor.login.store'))
        ->where('expired', null));
    expect($this->get(route('two-factor.login', ['recovery' => 1]))->inertiaProps('asksRecoveryCode'))->toBeTrue();
});

test('a password reset invalidates pending password MFA', function (): void {
    $user = User::factory()->withConfirmedMfa()->create();
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('two-factor.login'));
    $link = URL::signedRoute('app.password.reset', ['email' => $user->email, 'token' => Password::broker('users')->createToken($user)]);

    $this->postJson($link, ['password' => 'new-secure-password', 'password_confirmation' => 'new-secure-password'])->assertOk()->assertJsonPath('url', route('app.login'));

    $this->post(route('two-factor.login.store'), ['recovery_code' => 'recovery-code-one'])->assertSessionHasErrors('recovery_code');
    $this->assertGuest('web');
});

test('a new check for another change clears an abandoned step that expired before a passkey confirmation', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);
    session()->forget('auth.password_confirmed_at');
    AuthenticationSession::startOperation($user, 'set_password', null);
    $this->travel(16)->minutes();

    $this->postJson(route('app.frame.account.identity.store', $user->currentWorkspace), ['change' => 'link_account'])->assertOk();
    $options = $this->getJson(route('passkey.confirm-options'))->json('options');
    $challenge = base64_decode(strtr((string) $options['challenge'], '-_', '+/'), true);
    $assertion = buildRealPasskeyAssertion((string) $options['rpId'], config('fortify.passkeys.allowed_origins')[0], (string) $challenge);
    storePasskeyAssertionFor($user, $assertion);

    $this->postJson(route('passkey.confirm'), $assertion['payload'])
        ->assertOk()
        ->assertJson(['confirmed' => true]);
});

it('tells how an account without a usable provider signs in', function (Closure $email, string $step): void {
    ($this->ask)($email())->assertOk()->assertJsonPath('method.step', $step);
})->with([
    'a passkey under another letter case' => [function (): string {
        $user = User::factory()->create(['email' => 'mixedcase@example.com']);
        Passkey::create(['user_id' => $user->id, 'name' => 'Key', 'credential_id' => 'mixedcase-'.uniqid(), 'credential' => []]);

        return 'MixedCase@Example.com';
    }, 'passkey'],
    'GitHub alone, which is no longer offered' => [fn (): string => socialOnlyAccountFor('github'), 'password'],
    'no provider row at all' => [fn (): string => User::factory()->socialOnly()->create()->email, 'password'],
    'Microsoft while it is not configured' => [function (): string {
        config(['services.microsoft.client_id' => null]);

        return socialOnlyAccountFor('microsoft');
    }, 'password'],
    'Microsoft while it is configured' => [function (): string {
        config(['services.microsoft.client_id' => 'configured-client-id']);

        return socialOnlyAccountFor('microsoft');
    }, 'social'],
    'Google while sign-in with providers is off' => [function (): string {
        Feature::define(SocialAuth::class, false);
        Feature::flushCache();

        return socialOnlyAccountFor('google');
    }, 'password'],
]);

it('lets a member with a passkey sign in with the password instead', function (): void {
    $user = User::factory()->create();
    Passkey::create(['user_id' => $user->id, 'name' => 'Key', 'credential_id' => 'fallback-'.uniqid(), 'credential' => []]);

    ($this->ask)($user->email)->assertJsonPath('method.step', 'passkey');
    ($this->signIn)($user->email)->assertJsonPath('notice', null);

    $this->assertAuthenticatedAs($user);
});

it('names a new account after its address and asks it to verify the address before a workspace', function (): void {
    $email = 'jane.doe_smith@gmail.com';
    ($this->ask)($email);

    ($this->signUp)($email)->assertJsonPath('url', url()->getAppUrl());

    expect(User::query()->where('email', $email)->value('name'))->toBe('Jane Doe Smith');
    $this->get(url()->getAppUrl())->assertRedirect(route('app.verification'));
    $user = User::query()->where('email', $email)->sole();
    $user->markEmailAsVerified();
    $this->actingAs($user->fresh())->get(url()->getAppUrl())->assertRedirect(route('app.new'));
});

it('verifies an address from a live invitation only, and fires Verified', function (bool $expired): void {
    Event::fake([Verified::class]);
    Notification::fake();
    $workspace = Workspace::factory()->create();
    $email = 'Invited-Signup-'.uniqid().'@Gmail.com';
    $invitation = WorkspaceInvitation::factory()->create(['workspace_id' => $workspace->id, 'email' => $email]);
    $token = $invitation->issueToken();
    $invitation->save();
    if ($expired) {
        $invitation->forceFill(['expires_at' => now()->subDay()])->save();
    }

    session(['url.intended' => route('workspace-invitations.token.accept', ['token' => $token])]);
    ($this->ask)($email);
    ($this->signUp)($email)->assertJsonPath('refusal', null);

    $user = User::query()->where('email', mb_strtolower($email))->sole();
    expect($user->hasVerifiedEmail())->toBe(! $expired);
    if ($expired) {
        Event::assertNotDispatched(Verified::class);

        return;
    }

    Notification::assertNotSentTo($user, VerifyEmail::class);
    Event::assertDispatched(Verified::class, fn (Verified $event): bool => $event->user->is($user));
    $this->get(route('workspace-invitations.token.accept', ['token' => $token]))->assertOk();
    $this->post(route('workspace-invitations.token.join', ['token' => $token]))->assertRedirect(route('app.home', $workspace));
})->with(['live' => false, 'expired' => true]);

it('asks for the password when an account appears under another letter case before the sign-up', function (): void {
    $email = 'dup-case-'.uniqid().'@gmail.com';
    ($this->ask)(mb_strtoupper($email))->assertJsonPath('method.step', 'signup');
    User::factory()->create(['email' => $email]);

    ($this->signUp)(mb_strtoupper($email))->assertJson(['method' => ['step' => 'password'], 'refusal' => 'existing_account']);

    expect(User::query()->where('email', $email)->count())->toBe(1);
    $this->assertGuest();
});

it('stores a mixed-case sign-up in lower case and signs it in with any casing', function (): void {
    $local = 'MixedCase-'.uniqid();
    ($this->ask)("{$local}@Gmail.com");
    ($this->signUp)("{$local}@Gmail.com")->assertJsonPath('refusal', null);

    expect(User::query()->where('email', mb_strtolower("{$local}@Gmail.com"))->exists())->toBeTrue();
    auth()->guard('web')->logout();
    $this->app['session']->flush();

    ($this->ask)(mb_strtoupper($local).'@GMAIL.COM')->assertJsonPath('method.step', 'password');
    ($this->signIn)(mb_strtoupper($local).'@GMAIL.COM', 'Password123!')->assertJsonPath('notice', null);
    $this->assertAuthenticated();
});

it('lists each seeded local account, with its teammates under it, on a local install', function (): void {
    User::factory()->create(['email' => 'owner@relaticle.test']);
    User::factory()->create(['email' => 'admin@relaticle.test']);
    $this->app->detectEnvironment(fn (): string => 'local');

    $developers = $this->get(route('app.login'))->inertiaProps('developers');

    expect($developers['url'])->toBe(route('loginLinkLogin'))
        ->and(array_column($developers['rows'], 'email'))->toBe(['owner@relaticle.test', 'admin@relaticle.test'])
        ->and($developers['rows'][1])->toMatchArray(['isTeammate' => true, 'label' => WorkspaceRole::Admin->label()]);
});

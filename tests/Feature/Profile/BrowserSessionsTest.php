<?php

declare(strict_types=1);

use App\Enums\AuthMethod;
use App\Enums\SocialiteProvider;
use App\Http\Controllers\Auth\IdentityConfirmationRedirectController;
use App\Http\Middleware\EnsureAuthenticationComplete;
use App\Models\User;
use App\Models\UserSocialAccount;
use App\Support\Auth\AuthenticationSession;
use App\Support\Auth\IdentityConfirmation;
use App\Web\Account\Controllers\BrowserSessionController;
use Illuminate\Auth\SessionGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Session;
use Illuminate\Testing\TestResponse;
use Laravel\Fortify\Events\TwoFactorAuthenticationChallenged;
use Laravel\Passkeys\Passkey;

mutates(BrowserSessionController::class, IdentityConfirmation::class);
mutates(AuthenticationSession::class, IdentityConfirmationRedirectController::class);
mutates(EnsureAuthenticationComplete::class);

function otherSessionFor(User $user, string $id): void
{
    DB::table(config('session.table', 'sessions'))->insert([
        'id' => $id,
        'user_id' => $user->getAuthIdentifier(),
        'ip_address' => '127.0.0.1',
        'user_agent' => 'Mozilla/5.0',
        'payload' => base64_encode('test'),
        'last_activity' => time(),
    ]);
}

function endOtherSessions(User $user): TestResponse
{
    return test()->delete(route('app.frame.account.sessions.destroy', $user->currentWorkspace));
}

test('ends the other sessions after a recent proof, whatever way the member proves it', function (Closure $makeUser, Closure $prove): void {
    config(['session.driver' => 'database']);
    $user = $makeUser();
    $this->actingAs($user);
    AuthenticationSession::markComplete($user);
    $prove();

    endOtherSessions($user)->assertRedirect()->assertSessionHasNoErrors();

    expect(session('inertia.flash_data.toast.title'))->toBe(__('profile.notifications.logged_out_other_sessions.success'));
})->with([
    'a provider-only member' => [fn (): User => User::factory()->withWorkspace()->socialOnly()->create(), fn () => session()->put('auth.password_confirmed_at', time())],
    'a member with a password' => [fn (): User => User::factory()->withWorkspace()->create(), fn () => session()->put('auth.password_confirmed_at', time())],
    'a member with only a passkey, after the ceremony' => [function (): User {
        $user = User::factory()->withWorkspace()->create(['password' => null]);
        Passkey::create(['user_id' => $user->id, 'name' => 'Only Key', 'credential_id' => 'cred-'.uniqid(), 'credential' => []]);

        return $user;
    }, fn () => IdentityConfirmation::markConfirmed()],
    'a provider-only member ten seconds later' => [fn (): User => User::factory()->withWorkspace()->socialOnly()->create(), function (): void {
        session()->put('auth.password_confirmed_at', time());
        test()->travel(10)->seconds();
    }],
    'a proof a minute old' => [fn (): User => User::factory()->withWorkspace()->create(), fn () => session()->put('auth.password_confirmed_at', time() - 60)],
]);

test('refuses to end the other sessions without a proof, or with one older than the window', function (?int $age): void {
    config(['session.driver' => 'database']);
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);
    AuthenticationSession::markComplete($user);
    Passkey::create(['user_id' => $user->id, 'name' => 'My MacBook', 'credential_id' => 'cred-'.uniqid(), 'credential' => []]);
    session()->forget('auth.password_confirmed_at');
    if ($age !== null) {
        session()->put('auth.password_confirmed_at', time() - $age);
    }
    otherSessionFor($user, 'other-session-1');

    endOtherSessions($user)->assertSessionHasErrors(['identity' => __('profile.notifications.identity_confirmation_failed.title')]);

    expect(DB::table('sessions')->where('id', 'other-session-1')->exists())->toBeTrue();
})->with(['no proof' => null, 'a proof of about seventeen minutes' => 1000]);

test('deletes the other sessions, keeps the current one and rotates the remember token', function (): void {
    config(['session.driver' => 'database']);
    session()->put('auth.password_confirmed_at', time());
    $this->actingAs($user = User::factory()->withWorkspace()->create());
    AuthenticationSession::markComplete($user);
    $user->forceFill(['remember_token' => 'original-token'])->save();
    $currentSessionId = Session::getId();
    foreach ([$currentSessionId, 'other-session-1', 'other-session-2'] as $id) {
        otherSessionFor($user, $id);
    }

    $this->withCookie(config('session.cookie'), $currentSessionId);
    endOtherSessions($user)->assertRedirect();

    expect(DB::table('sessions')->where('id', $currentSessionId)->exists())->toBeTrue()
        ->and(DB::table('sessions')->whereIn('id', ['other-session-1', 'other-session-2'])->exists())->toBeFalse()
        ->and($user->refresh()->remember_token)->not->toBe('original-token');
});

test('a restored session with enrolled MFA is suspended before reaching a protected page', function (): void {
    $user = User::factory()->withWorkspace()->withConfirmedMfa()->create();
    $user->forceFill(['remember_token' => 'original-remember-token'])->save();

    $this->actingAs($user);

    $this->get(route('app.home', $user->currentWorkspace))
        ->assertRedirect(route('two-factor.login'));

    $this->assertGuest('web');
    expect(session('auth.pending.method'))->toBe('remembered');
    expect($user->fresh()->remember_token)->toBe('original-remember-token');
});

test('completes a sign-in that was pending with the old remember flag', function (): void {
    $user = User::factory()->withWorkspace()->withConfirmedMfa()->create();
    AuthenticationSession::begin($user, AuthMethod::PASSWORD, null);
    session()->put('auth.pending.remember', true);

    $response = $this->post(route('two-factor.login.store'), [
        'recovery_code' => 'recovery-code-one',
    ]);

    $response->assertRedirect();
    $this->assertAuthenticatedAs($user);
    $response->assertCookieMissing('remember_web_'.sha1(SessionGuard::class));
});

test('the recaller cookie of an incomplete session restores nothing', function (): void {
    $user = User::factory()->withWorkspace()->withConfirmedMfa()->create(['remember_token' => 'issued-before-the-change']);
    $recaller = 'remember_web_'.sha1(SessionGuard::class);
    $hash = $user->password;

    $this->withCookie($recaller, "{$user->getKey()}|issued-before-the-change|{$hash}")
        ->get(route('app.home', $user->currentWorkspace))
        ->assertRedirect(route('app.login'));

    $this->assertGuest('web');
});

test('a restored session stays challenged across repeated requests until MFA completes', function (): void {
    $user = User::factory()->withWorkspace()->withConfirmedMfa()->create();
    $this->actingAs($user);

    $dashboard = route('app.home', $user->currentWorkspace);

    $this->get($dashboard)->assertRedirect(route('two-factor.login'));
    $this->assertGuest('web');

    $this->get($dashboard)->assertRedirect();
    $this->assertGuest('web');
});

test('completing the challenge after a restored-session suspension resumes the original destination', function (): void {
    $user = User::factory()->withWorkspace()->withConfirmedMfa()->create();
    $workspace = $user->currentWorkspace;
    $this->actingAs($user);

    $this->get("/app/{$workspace->slug}/companies")->assertRedirect(route('two-factor.login'));
    $this->assertGuest('web');

    $this->post(route('two-factor.login.store'), [
        'recovery_code' => 'recovery-code-one',
    ])->assertRedirect("/app/{$workspace->slug}/companies");

    $this->assertAuthenticatedAs($user);
});
test('suspending a non-remembered incomplete session does not escalate into a persistent remember-me cookie', function (): void {
    $user = User::factory()->withWorkspace()->withConfirmedMfa()->create();
    $this->actingAs($user);

    $this->get(route('app.home', $user->currentWorkspace))
        ->assertRedirect(route('two-factor.login'));

    $this->assertGuest('web');

    $response = $this->post(route('two-factor.login.store'), [
        'recovery_code' => 'recovery-code-one',
    ]);

    $response->assertRedirect();
    $this->assertAuthenticatedAs($user);

    $recallerName = 'remember_web_'.sha1(SessionGuard::class);
    $response->assertCookieMissing($recallerName);
});

test('a restored session with enrolled MFA dispatches the same challenge event every other primary method uses', function (): void {
    Event::fake([TwoFactorAuthenticationChallenged::class]);

    $user = User::factory()->withWorkspace()->withConfirmedMfa()->create();
    $this->actingAs($user);

    $this->get(route('app.home', $user->currentWorkspace))
        ->assertRedirect(route('two-factor.login'));

    Event::assertDispatched(
        TwoFactorAuthenticationChallenged::class,
        fn (TwoFactorAuthenticationChallenged $event): bool => $event->user->is($user),
    );
});

test('opening the dialog without starting the round trip records nothing to reopen', function (): void {
    $user = User::factory()->withWorkspace()->socialOnly()->create();
    $this->actingAs($user);
    AuthenticationSession::markComplete($user);
    UserSocialAccount::factory()->create(['user_id' => $user->id, 'provider_name' => SocialiteProvider::GOOGLE->value]);
    $security = route('app.settings.security', $user->currentWorkspace);

    $this->postJson(route('app.frame.account.identity.store', $user->currentWorkspace), ['change' => 'end_sessions'])->assertExactJson(['isProven' => false]);
    IdentityConfirmation::markConfirmed();

    expect($this->get($security)->inertiaProps('identity.resumed'))->toBeNull();
});

test('a round trip that returns without the proof is not reopened by a later unrelated confirmation', function (): void {
    $user = User::factory()->withWorkspace()->socialOnly()->create();
    $this->actingAs($user);
    AuthenticationSession::markComplete($user);
    UserSocialAccount::factory()->create(['user_id' => $user->id, 'provider_name' => SocialiteProvider::GOOGLE->value]);
    $security = route('app.settings.security', $user->currentWorkspace);

    $this->postJson(route('app.frame.account.identity.store', $user->currentWorkspace), ['change' => 'end_sessions', 'provider' => 'google'])->assertOk();
    expect($this->get($security)->inertiaProps('identity.resumed'))->toBeNull();

    IdentityConfirmation::markConfirmed();

    expect($this->get($security)->inertiaProps('identity.resumed'))->toBeNull();
});

test('rotates the remember token and does not claim other sessions ended when the session driver cannot list them', function (): void {
    config(['session.driver' => 'array']);
    session()->put('auth.password_confirmed_at', time());

    $this->actingAs($user = User::factory()->withWorkspace()->create());
    AuthenticationSession::markComplete($user);
    $user->forceFill(['remember_token' => 'other-device-token'])->save();

    endOtherSessions($user)->assertRedirect();

    expect(session('inertia.flash_data.toast.title'))->toBe(__('profile.notifications.logged_out_other_sessions.remembered_only', ['minutes' => config('session.lifetime')]));

    expect($user->refresh()->remember_token)->not->toBe('other-device-token');
});

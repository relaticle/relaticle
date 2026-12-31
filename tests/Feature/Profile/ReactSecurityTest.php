<?php

declare(strict_types=1);

use App\Actions\Auth\ConfirmIdentity;
use App\Domain\Account\Actions\StartMfaEnrollment;
use App\Domain\Account\Queries\BrowserSessionsQuery;
use App\Enums\SocialiteProvider;
use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\UserSocialAccount;
use App\Support\Auth\AuthenticationSession;
use App\Web\Account\Controllers\BrowserSessionController;
use App\Web\Account\Controllers\IdentityCheckController;
use App\Web\Account\Controllers\PasskeyController;
use App\Web\Account\Controllers\PasswordController;
use App\Web\Account\Controllers\RecoveryCodeController;
use App\Web\Account\Controllers\SecurityController;
use App\Web\Account\Controllers\SocialAccountController;
use App\Web\Account\Controllers\TwoFactorController;
use App\Web\Account\Enums\GuardedChange;
use App\Web\Account\Presenters\IdentityProps;
use App\Web\Account\Support\IdentityCheck;
use App\Web\Account\ViewModels\SecurityViewModel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Laravel\Fortify\Fortify;
use Laravel\Socialite\Facades\Socialite;
use PragmaRX\Google2FA\Google2FA;

mutates(
    BrowserSessionController::class,
    BrowserSessionsQuery::class,
    ConfirmIdentity::class,
    GuardedChange::class,
    IdentityCheck::class,
    IdentityCheckController::class,
    IdentityProps::class,
    PasskeyController::class,
    PasswordController::class,
    RecoveryCodeController::class,
    SecurityController::class,
    SecurityViewModel::class,
    SocialAccountController::class,
    StartMfaEnrollment::class,
    TwoFactorController::class,
);

beforeEach(function (): void {
    // A viewer, because the account belongs to the member whatever the role.
    $this->workspace = User::factory()->withWorkspace()->create()->currentWorkspace;
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $this->page = "/app/{$this->workspace->slug}/settings/security";
    $this->account = "/app/{$this->workspace->slug}/frame/account";

    $this->join = function (User $user): User {
        $this->workspace->users()->attach($user, ['role' => WorkspaceRole::Viewer->value]);
        $user->switchWorkspace($this->workspace);
        $this->actingAs($user);
        AuthenticationSession::markComplete($user);

        return $user;
    };

    $this->prove = fn (string $change, ?string $target = null, array $proof = ['password' => 'password']): TestResponse => $this->postJson("{$this->account}/identity", ['change' => $change, 'target' => $target, ...$proof]);
    $this->google = fn (User $user, string $id = 'google-1'): UserSocialAccount => UserSocialAccount::factory()->create([
        'user_id' => $user->id,
        'provider_name' => SocialiteProvider::GOOGLE->value,
        'provider_id' => $id,
        'email' => "{$id}@example.com",
    ]);
    $this->returnFromGoogle = function (string $url, string $id = 'google-1'): void {
        $this->from($this->page)->get($url)->assertRedirect();
        Socialite::fake('google', makeSocialiteUser($id, 'Gina', "{$id}@example.com"));
        $this->get(route('auth.socialite.confirm.callback', ['provider' => 'google', 'code' => 'accepted']))->assertRedirect($this->page);
    };
});

dataset('guarded writes', [
    'a new password' => ['PUT', 'password', ['password' => 'new-password', 'password_confirmation' => 'new-password']],
    'a passkey' => ['DELETE', 'passkeys/{passkey}'],
    'an account of a provider' => ['DELETE', 'sign-in-accounts/{linked}'],
    'two-factor off' => ['DELETE', 'two-factor'],
    'the recovery codes' => ['GET', 'recovery-codes'],
    'new recovery codes' => ['POST', 'recovery-codes'],
]);

it('refuses a change without a proof, and with the proof of another change', function (string $method, string $path, array $data = []): void {
    $user = ($this->join)(User::factory()->withConfirmedMfa()->create());
    $path = str_replace(['{passkey}', '{linked}'], [(string) createPasskey($user)->id, ($this->google)($user)->id], $path);
    $state = fn (): array => [$user->fresh()->getAttributes(), $user->passkeys()->count(), $user->socialAccounts()->count()];
    $before = $state();

    $this->json($method, "{$this->account}/{$path}", $data)->assertJsonValidationErrorFor('identity');

    AuthenticationSession::startOperation($user, 'manage_mfa', 'enable');
    AuthenticationSession::proveOperation($user, 'manage_mfa', 'enable');
    $this->json($method, "{$this->account}/{$path}", $data)->assertJsonValidationErrorFor('identity');

    expect($state())->toBe($before);
})->with('guarded writes');

it('takes a proof of identity only from the right password and code', function (): void {
    ($this->join)(User::factory()->withConfirmedMfa()->create());
    $secret = Fortify::currentEncrypter()->decrypt(auth()->user()->two_factor_secret);

    ($this->prove)('disable_mfa', proof: [])->assertOk()->assertExactJson(['isProven' => false]);
    ($this->prove)('disable_mfa')->assertJsonValidationErrorFor('code');
    ($this->prove)('disable_mfa', proof: ['password' => 'wrong', 'code' => resolve(Google2FA::class)->getCurrentOtp($secret)])->assertJsonValidationErrorFor('password');
    ($this->prove)('disable_mfa', proof: ['password' => 'password', 'code' => '000000'])->assertJsonValidationErrorFor('code');
    ($this->prove)('disable_mfa', proof: ['password' => 'password', 'recovery_code' => 'nope'])->assertJsonValidationErrorFor('recovery_code');
    $this->deleteJson("{$this->account}/two-factor")->assertJsonValidationErrorFor('identity');

    ($this->prove)('disable_mfa', proof: ['password' => 'password', 'code' => resolve(Google2FA::class)->getCurrentOtp($secret)])->assertExactJson(['isProven' => true]);
    $this->delete("{$this->account}/two-factor")->assertInertiaFlash('toast.title', 'Two-factor authentication is off.');

    expect(auth()->user()->fresh()->hasEnabledTwoFactorAuthentication())->toBeFalse();
});

it('never takes the proof for the sessions as one for something else', function (): void {
    ($this->join)(User::factory()->create());

    ($this->prove)('enable_mfa', proof: [])->assertExactJson(['isProven' => false]);
    ($this->prove)('end_sessions')->assertExactJson(['isProven' => true]);

    $this->postJson("{$this->account}/two-factor")->assertJsonValidationErrorFor('identity');
    ($this->prove)('link_account', proof: [])->assertExactJson(['isProven' => false]);
    ($this->prove)('end_sessions', proof: [])->assertExactJson(['isProven' => true]);
});

it('stops asking for a password after too many wrong ones', function (): void {
    ($this->join)(User::factory()->create());

    foreach (range(1, 20) as $attempt) {
        $answer = ($this->prove)('set_password', proof: ['password' => "wrong-{$attempt}"]);

        if (! str_contains((string) $answer->json('errors.password.0'), 'incorrect')) {
            break;
        }
    }

    expect($attempt)->toBeLessThan(20);
    ($this->prove)('set_password')->assertUnprocessable()->assertJsonValidationErrorFor('password');
});

it('sets a new password once per proof and stays signed in', function (): void {
    $user = ($this->join)(User::factory()->create());
    $this->get($this->page)->assertOk();
    $password = ['password' => 'new-password', 'password_confirmation' => 'new-password'];

    $this->putJson("{$this->account}/password", ['password' => 'new-password', 'password_confirmation' => 'other'])->assertJsonValidationErrorFor('password');
    ($this->prove)('set_password')->assertExactJson(['isProven' => true]);
    $this->from($this->page)->put("{$this->account}/password", $password)->assertRedirect($this->page)->assertInertiaFlash('toast.title', 'Saved');

    expect(Hash::check('new-password', $user->fresh()->password))->toBeTrue();
    $this->get($this->page)->assertOk();
    $this->putJson("{$this->account}/password", $password)->assertJsonValidationErrorFor('identity');
});

it('renames and removes only a passkey of the member', function (): void {
    $user = ($this->join)(User::factory()->create());
    $passkey = createPasskey($user, 'Old laptop');
    $foreign = createPasskey(User::factory()->create(), 'Foreign');

    $this->put("{$this->account}/passkeys/{$passkey->id}", ['name' => ''])->assertSessionHasErrors('name');
    $this->put("{$this->account}/passkeys/{$passkey->id}", ['name' => 'New laptop'])->assertInertiaFlash('toast.title', 'Passkey renamed.');
    $this->put("{$this->account}/passkeys/{$foreign->id}", ['name' => 'Mine'])->assertNotFound();
    expect([$passkey->fresh()->name, $foreign->fresh()->name])->toBe(['New laptop', 'Foreign']);

    ($this->prove)('delete_passkey', (string) $foreign->id)->assertOk();
    $this->delete("{$this->account}/passkeys/{$passkey->id}")->assertSessionHasErrors('identity');
    $this->delete("{$this->account}/passkeys/{$foreign->id}")->assertNotFound();
    $this->assertModelExists($passkey);
    $this->assertModelExists($foreign);

    ($this->prove)('delete_passkey', (string) $passkey->id)->assertOk();
    $this->delete("{$this->account}/passkeys/{$passkey->id}")->assertInertiaFlash('toast.title', 'Passkey removed.');
    $this->assertModelMissing($passkey);
});

it('keeps the last way to sign in', function (): void {
    $user = ($this->join)(User::factory()->create(['password' => null]));
    $passkey = createPasskey($user);
    AuthenticationSession::startOperation($user, 'delete_passkey', (string) $passkey->id);
    AuthenticationSession::proveOperation($user, 'delete_passkey', (string) $passkey->id);

    $this->deleteJson("{$this->account}/passkeys/{$passkey->id}")->assertJsonValidationErrorFor('identity');
    $this->assertModelExists($passkey);

    $passkey->delete();
    $linked = ($this->google)($user);
    AuthenticationSession::startOperation($user, 'unlink_provider', $linked->id);
    AuthenticationSession::proveOperation($user, 'unlink_provider', $linked->id);

    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('accounts.0.canLeave', false));
    $this->deleteJson("{$this->account}/sign-in-accounts/{$linked->id}")->assertUnprocessable();
    $this->assertModelExists($linked);
});

it('disconnects only an account of the member', function (): void {
    $user = ($this->join)(User::factory()->create());
    $linked = ($this->google)($user);
    $foreign = ($this->google)(User::factory()->create(), 'google-2');

    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->has('accounts', 1)
        ->where('accounts.0.address', 'google-1@example.com')
        ->where('accounts.0.canLeave', true));

    ($this->prove)('unlink_provider', $foreign->id)->assertOk();
    $this->delete("{$this->account}/sign-in-accounts/{$foreign->id}")->assertNotFound();
    ($this->prove)('unlink_provider', $linked->id)->assertOk();
    $this->delete("{$this->account}/sign-in-accounts/{$linked->id}")->assertInertiaFlash('toast.title', 'Account disconnected.');

    $this->assertModelExists($foreign);
    $this->assertModelMissing($linked);
});

it('turns two-factor on with a code from the app', function (): void {
    $user = ($this->join)(User::factory()->create());

    $this->postJson("{$this->account}/two-factor")->assertJsonValidationErrorFor('identity');
    expect($user->fresh()->two_factor_secret)->toBeNull();

    ($this->prove)('enable_mfa')->assertOk();
    $secret = $this->postJson("{$this->account}/two-factor")->assertOk()->json('enrollment.secret');
    $this->putJson("{$this->account}/two-factor", ['secret' => $secret, 'code' => '000000'])->assertJsonValidationErrorFor('code');
    $this->putJson("{$this->account}/two-factor", ['secret' => 'JBSWY3DPEHPK3PXP', 'code' => resolve(Google2FA::class)->getCurrentOtp('JBSWY3DPEHPK3PXP')])->assertJsonValidationErrorFor('code');
    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeFalse();

    $codes = $this->putJson("{$this->account}/two-factor", ['secret' => $secret, 'code' => resolve(Google2FA::class)->getCurrentOtp($secret)])->assertOk()->json('recoveryCodes');
    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue()
        ->and($codes)->toHaveCount(8)->toBe($user->fresh()->recoveryCodes());

    // A second tab that still shows the setup never replaces the secret in use.
    AuthenticationSession::startOperation($user->fresh(), 'manage_mfa', 'enable');
    AuthenticationSession::proveOperation($user->fresh(), 'manage_mfa', 'enable');
    $this->postJson("{$this->account}/two-factor")->assertOk()->assertExactJson(['enrollment' => null]);
    expect(Fortify::currentEncrypter()->decrypt($user->fresh()->two_factor_secret))->toBe($secret);
});

it('shows the recovery codes and makes new ones, each once per proof', function (): void {
    $user = ($this->join)(User::factory()->withConfirmedMfa()->create());
    $old = $user->recoveryCodes();
    $prove = function (string $target) use ($user): void {
        AuthenticationSession::startOperation($user->fresh(), 'manage_mfa', $target);
        AuthenticationSession::proveOperation($user->fresh(), 'manage_mfa', $target);
    };

    $prove('show_recovery_codes');
    $this->getJson("{$this->account}/recovery-codes")->assertExactJson(['recoveryCodes' => $old]);
    $this->getJson("{$this->account}/recovery-codes")->assertJsonValidationErrorFor('identity');

    $prove('regenerate_recovery_codes');
    $new = $this->postJson("{$this->account}/recovery-codes")->assertOk()->json('recoveryCodes');
    expect(array_intersect($new, $old))->toBe([])
        ->and($user->fresh()->recoveryCodes())->toBe($new);
});

it('lists the sessions of the member and ends the others', function (): void {
    config()->set(['session.driver' => 'database', 'session.lottery' => [0, 100]]);
    $user = ($this->join)(User::factory()->create());
    $stranger = User::factory()->create();
    $agents = ['phone' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1', 'odd' => ''];

    foreach ([['phone', $user], ['odd', $user], ['stranger', $stranger]] as $age => [$id, $owner]) {
        DB::table('sessions')->insert(['id' => $id, 'user_id' => $owner->id, 'ip_address' => '10.0.0.1', 'user_agent' => $agents[$id] ?? 'x', 'payload' => '', 'last_activity' => now()->subHours($age + 1)->getTimestamp()]);
    }

    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->has('sessions', 2)
        ->where('sessions.0', ['platform' => 'iOS', 'browser' => 'Safari', 'isDesktop' => false, 'address' => '10.0.0.1', 'isCurrent' => false, 'lastActive' => '1 hour ago'])
        ->where('sessions.1.platform', null));

    $this->deleteJson("{$this->account}/sessions")->assertJsonValidationErrorFor('identity');
    ($this->prove)('end_sessions')->assertOk();
    $this->delete("{$this->account}/sessions")->assertRedirect();

    expect(session('inertia.flash_data.toast.title'))->toBe('All other browser sessions have been logged out successfully.')
        ->and(DB::table('sessions')->whereIn('id', ['phone', 'odd', 'stranger'])->pluck('id')->all())->toBe(['stranger']);
    $this->get($this->page)->assertOk();
});

it('opens the dialog again after the trip to the only provider, already proven', function (string $change, bool $needsTarget, string $method, string $path, int $status): void {
    $user = ($this->join)(User::factory()->socialOnly()->create());
    ($this->google)($user);
    $target = $needsTarget ? ($this->google)($user, 'google-2')->id : null;

    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('identity.hasPassword', false)
        ->where('identity.providers.0.name', 'google')
        ->where('identity.resumed', null));

    $url = ($this->prove)($change, $target, ['provider' => 'google'])->assertOk()->json('url');
    ($this->returnFromGoogle)($url);

    $this->get($this->page, ['Purpose' => 'prefetch'])->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('identity.resumed', null));
    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('identity.resumed', ['change' => $change, 'target' => $target]));
    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('identity.resumed', null));

    ($this->prove)($change, $target, [])->assertExactJson(['isProven' => true]);
    $this->json($method, "{$this->account}/".str_replace('{target}', (string) $target, $path))->assertStatus($status);
})->with([
    'two-factor' => ['enable_mfa', false, 'POST', 'two-factor', 200],
    'sessions' => ['end_sessions', false, 'DELETE', 'sessions', 302],
    'an account' => ['unlink_provider', true, 'DELETE', 'sign-in-accounts/{target}', 302],
]);

it('proves nothing with the wrong account of the provider', function (): void {
    ($this->google)(($this->join)(User::factory()->socialOnly()->create()));

    $this->from($this->page)->get(($this->prove)('enable_mfa', null, ['provider' => 'google'])->json('url'))->assertRedirect();
    Socialite::fake('google', makeSocialiteUser('somebody-else', 'Eve', 'eve@example.com'));
    $this->get(route('auth.socialite.confirm.callback', ['provider' => 'google', 'code' => 'accepted']))->assertRedirect();

    ($this->prove)('enable_mfa', null, [])->assertExactJson(['isProven' => false]);
    $this->postJson("{$this->account}/two-factor")->assertJsonValidationErrorFor('identity');
});

<?php

declare(strict_types=1);

use App\Actions\Auth\ConfirmIdentity;
use App\Actions\Passkeys\DeletePasskey;
use App\Enums\SocialiteProvider;
use App\Features\SocialAuth;
use App\Models\User;
use App\Models\UserSocialAccount;
use App\Support\Auth\AuthenticationSession;
use App\Support\Auth\IdentityConfirmation;
use App\Web\Account\Controllers\IdentityCheckController;
use App\Web\Account\Controllers\PasskeyController;
use App\Web\Account\Presenters\IdentityProps;
use App\Web\Account\Support\IdentityCheck;
use App\Web\Account\ViewModels\SecurityViewModel;
use Database\Factories\UserFactory;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Laravel\Passkeys\Passkey;
use Laravel\Pennant\Feature;
use Laravel\Socialite\Facades\Socialite;
use Tests\Helpers\PasskeyAssertionFixture;

mutates(
    DeletePasskey::class,
    PasskeyController::class,
    IdentityCheckController::class,
    IdentityCheck::class,
    IdentityProps::class,
    SecurityViewModel::class,
    ConfirmIdentity::class,
    IdentityConfirmation::class,
    AuthenticationSession::class,
);

beforeEach(function (): void {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    session()->forget('auth.password_confirmed_at');

    $this->member = function (?User $user = null): User {
        $user ??= User::factory()->withWorkspace()->create();
        $this->actingAs($user);
        AuthenticationSession::markComplete($user);

        return $user;
    };
    $this->prove = fn (User $user, string $change, ?string $target = null, array $proof = ['password' => 'password']): TestResponse => $this->postJson(route('app.frame.account.identity.store', $user->currentWorkspace), ['change' => $change, 'target' => $target, ...$proof]);
    $this->security = fn (User $user): string => route('app.settings.security', $user->currentWorkspace);
    $this->removeKey = fn (User $user, Passkey $passkey): TestResponse => $this->deleteJson(route('app.frame.account.passkeys.destroy', [$user->currentWorkspace, $passkey->id]));
    $this->register = function (): TestResponse {
        $options = $this->getJson(route('passkey.registration-options'))->assertOk()->json('options');
        $challenge = base64_decode(strtr($options['challenge'], '-_', '+/'), true);
        $credential = PasskeyAssertionFixture::registration($options['rp']['id'], config('fortify.passkeys.allowed_origins')[0], $challenge);

        return $this->postJson(route('passkey.store'), ['name' => 'Work laptop', 'credential' => $credential]);
    };
    $this->addWithoutCeremony = fn (): TestResponse => $this->postJson(route('passkey.store'), ['name' => 'Attacker Device']);
    $this->returnFromGoogle = function (User $user, string $change): UserSocialAccount {
        $account = UserSocialAccount::factory()->create(['user_id' => $user->id, 'provider_name' => SocialiteProvider::GOOGLE->value]);
        $url = ($this->prove)($user, $change, proof: ['provider' => 'google'])->assertOk()->json('url');
        $this->from(($this->security)($user))->get($url)->assertRedirect();
        Socialite::fake('google', makeSocialiteUser((string) $account->provider_id, $user->name, $user->email));

        return $account;
    };
});

it('lists only the passkeys of the member on the security page', function (): void {
    $user = ($this->member)();
    $this->get(($this->security)($user))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->has('passkeys', 0));

    createPasskey($user, 'My MacBook');
    createPasskey(User::factory()->create(), 'Other Device');

    $this->get(($this->security)($user))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->has('passkeys', 1)
        ->where('passkeys.0.name', 'My MacBook'));
});

it('stores a verified passkey once the password proves the member', function (): void {
    $user = ($this->member)();

    ($this->prove)($user, 'add_passkey')->assertExactJson(['isProven' => true]);
    ($this->register)()->assertOk();

    expect($user->passkeys()->sole()->name)->toBe('Work laptop');
    ($this->addWithoutCeremony)()->assertJsonValidationErrorFor('identity');
    expect($user->passkeys()->count())->toBe(1);
});

it('adds no passkey without a proof, or with a wrong password', function (bool $hasPassword, array $proof): void {
    $user = ($this->member)(User::factory()->withWorkspace()->create($hasPassword ? [] : ['password' => null]));

    $answer = ($this->prove)($user, 'add_passkey', proof: $proof);

    $proof === [] ? $answer->assertExactJson(['isProven' => false]) : $answer->assertJsonValidationErrorFor('password');
    ($this->addWithoutCeremony)()->assertStatus(423);
    expect($user->passkeys()->count())->toBe(0)
        ->and(session('auth.password_confirmed_at'))->toBeNull();
})->with([
    'a member with a password and no proof' => [true, []],
    'a wrong password' => [true, ['password' => 'wrong-password']],
    'a member without a password' => [false, []],
]);

it('asks a member with a passkey for the passkey ceremony, and takes the password instead', function (): void {
    $user = ($this->member)();
    createPasskey($user, 'Existing Key');

    $this->get(($this->security)($user))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('identity.passkey', IdentityProps::passkeyRoutes()));
    ($this->prove)($user, 'add_passkey', proof: [])->assertExactJson(['isProven' => false]);
    ($this->prove)($user, 'add_passkey', proof: ['password' => 'wrong-password'])->assertJsonValidationErrorFor('password');
    ($this->prove)($user, 'add_passkey')->assertExactJson(['isProven' => true]);

    ($this->addWithoutCeremony)()->assertJsonMissingValidationErrors('identity')->assertJsonValidationErrorFor('credential');
});

it('asks for a new proof to add or remove a passkey even right after another one', function (string $change, bool $hasPassword): void {
    $user = ($this->member)(User::factory()->withWorkspace()->create($hasPassword ? [] : ['password' => null]));
    $passkey = createPasskey($user, 'Existing Key');
    $target = $change === 'delete_passkey' ? (string) $passkey->id : null;
    IdentityConfirmation::markConfirmed();

    ($this->prove)($user, $change, $target, ['forged_attempt_id' => 'forged-attempt-id', 'identity_attempt_id' => 'forged-attempt-id'])->assertExactJson(['isProven' => false]);

    ($this->removeKey)($user, $passkey)->assertJsonValidationErrorFor('identity');
    ($this->addWithoutCeremony)()->assertJsonValidationErrorFor('identity');
    $this->assertModelExists($passkey);
    expect($user->passkeys()->count())->toBe(1);
})->with(['add_passkey', 'delete_passkey'])->with(['with a password' => true, 'without a password' => false]);

it('removes a passkey once the password proves the member, and not with a wrong one', function (): void {
    $user = ($this->member)();
    $passkey = createPasskey($user, 'Delete Me');

    ($this->prove)($user, 'delete_passkey', (string) $passkey->id, ['password' => 'wrong-password'])->assertJsonValidationErrorFor('password');
    ($this->removeKey)($user, $passkey)->assertJsonValidationErrorFor('identity');
    $this->assertModelExists($passkey);

    ($this->prove)($user, 'delete_passkey', (string) $passkey->id)->assertExactJson(['isProven' => true]);
    ($this->removeKey)($user, $passkey)->assertRedirect();
    $this->assertModelMissing($passkey);
});

it('removes a passkey once the passkey ceremony has proven this attempt', function (): void {
    $user = ($this->member)(User::factory()->withWorkspace()->create(['password' => null]));
    $passkey = createPasskey($user, 'Existing Key');
    $backup = createPasskey($user, 'Backup Key');

    ($this->prove)($user, 'delete_passkey', (string) $passkey->id, [])->assertExactJson(['isProven' => false]);
    AuthenticationSession::proveOperation($user, 'delete_passkey', (string) $passkey->id);

    ($this->removeKey)($user, $passkey)->assertRedirect();
    $this->assertModelMissing($passkey);
    $this->assertModelExists($backup);
});

it('never adds a passkey with a proof of another change, or an expired one', function (string $case): void {
    $user = ($this->member)(User::factory()->withWorkspace()->socialOnly()->create());

    match ($case) {
        'another change' => [AuthenticationSession::startOperation($user, 'set_password', null), AuthenticationSession::proveOperation($user, 'set_password', null)],
        'a proof that came after the attempt' => [($this->prove)($user, 'add_passkey', proof: []), AuthenticationSession::startOperation($user, 'manage_mfa', 'enable'), AuthenticationSession::proveOperation($user, 'manage_mfa', 'enable')],
        'an expired proof' => [AuthenticationSession::startOperation($user, 'add_passkey', null), AuthenticationSession::proveOperation($user, 'add_passkey', null), $this->travel(16)->minutes()],
    };

    ($this->prove)($user, 'add_passkey', proof: [])->assertExactJson(['isProven' => false]);
    IdentityConfirmation::markConfirmed();
    ($this->addWithoutCeremony)()->assertJsonValidationErrorFor('identity');
    expect($user->passkeys()->count())->toBe(0);
})->with(['another change', 'a proof that came after the attempt', 'an expired proof']);

it('opens the passkey dialog again after the trip to the only provider, with the same attempt', function (): void {
    $user = ($this->member)(User::factory()->withWorkspace()->socialOnly()->create());
    ($this->returnFromGoogle)($user, 'add_passkey');
    $attempt = AuthenticationSession::pendingOperation()['id'];

    $this->get(route('auth.socialite.confirm.callback', ['provider' => 'google', 'code' => 'accepted']))->assertRedirect(($this->security)($user));

    $this->get(($this->security)($user))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('identity.resumed', ['change' => 'add_passkey', 'target' => null]));
    ($this->prove)($user, 'add_passkey', proof: [])->assertExactJson(['isProven' => true]);
    expect(AuthenticationSession::pendingOperation()['id'])->toBe($attempt);
    ($this->register)()->assertOk();
});

it('opens no dialog again after an abandoned trip, for another member or once the proof has expired', function (string $case): void {
    $user = ($this->member)(User::factory()->withWorkspace()->socialOnly()->create());
    ($this->returnFromGoogle)($user, 'add_passkey');

    match ($case) {
        'an abandoned trip' => IdentityConfirmation::markConfirmed(),
        'another member' => [IdentityConfirmation::markConfirmed(), $user = ($this->member)()],
        'an expired proof' => [$this->get(route('auth.socialite.confirm.callback', ['provider' => 'google', 'code' => 'accepted']))->assertRedirect(), $this->travelTo(now()->addMinutes(16))],
    };

    $this->get(($this->security)($user))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('identity.resumed', null));
})->with(['an abandoned trip', 'another member', 'an expired proof']);

it('reports passkey ownership via hasPasskey', function (): void {
    expect($this->user->hasPasskey())->toBeFalse();

    createPasskey($this->user);

    expect($this->user->refresh()->hasPasskey())->toBeTrue();
});

it('returns 422 when direct passkey deletion would remove the last primary method', function (bool $mfa): void {
    $user = User::factory()->when($mfa, fn (UserFactory $factory): UserFactory => $factory->withConfirmedMfa())->create(['password' => null]);
    $this->actingAs($user);
    $passkey = createPasskey($user, 'Only Key');
    AuthenticationSession::markComplete($user);
    AuthenticationSession::startOperation($user, 'delete_passkey', (string) $passkey->id);
    AuthenticationSession::proveOperation($user, 'delete_passkey', (string) $passkey->id);
    IdentityConfirmation::markConfirmed();

    $this->deleteJson(route('passkey.destroy', ['passkey' => $passkey->id]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('identity');

    $this->assertModelExists($passkey);
})->with(['without MFA' => false, 'MFA is not a primary method' => true]);

it('can remove its only passkey when a linked provider remains available', function (): void {
    $user = User::factory()->socialOnly()->create();
    $this->actingAs($user);
    UserSocialAccount::factory()->create(['user_id' => $user->id, 'provider_name' => SocialiteProvider::GOOGLE->value]);
    $passkey = createPasskey($user, 'Only Key');
    AuthenticationSession::startOperation($user, 'delete_passkey', (string) $passkey->id);
    AuthenticationSession::proveOperation($user, 'delete_passkey', (string) $passkey->id);
    IdentityConfirmation::markConfirmed();

    $this->deleteJson(route('passkey.destroy', ['passkey' => $passkey->id]))->assertOk();

    $this->assertModelMissing($passkey);
});

it('does not count a disabled provider as another primary method', function (): void {
    $user = User::factory()->socialOnly()->create();
    $this->actingAs($user);
    Feature::for(null)->deactivate(SocialAuth::class);
    UserSocialAccount::factory()->create(['user_id' => $user->id, 'provider_name' => SocialiteProvider::GOOGLE->value]);
    $passkey = createPasskey($user, 'Only Key');
    AuthenticationSession::startOperation($user, 'delete_passkey', (string) $passkey->id);
    AuthenticationSession::proveOperation($user, 'delete_passkey', (string) $passkey->id);
    IdentityConfirmation::markConfirmed();

    $this->deleteJson(route('passkey.destroy', ['passkey' => $passkey->id]))->assertUnprocessable();

    $this->assertModelExists($passkey);
});

it('does not count a provider without a client id as another primary method', function (): void {
    $user = User::factory()->socialOnly()->create();
    $this->actingAs($user);
    config(['services.google.client_id' => null]);
    UserSocialAccount::factory()->create(['user_id' => $user->id, 'provider_name' => SocialiteProvider::GOOGLE->value]);
    $passkey = createPasskey($user, 'Only Key');
    AuthenticationSession::startOperation($user, 'delete_passkey', (string) $passkey->id);
    AuthenticationSession::proveOperation($user, 'delete_passkey', (string) $passkey->id);
    IdentityConfirmation::markConfirmed();

    $this->deleteJson(route('passkey.destroy', ['passkey' => $passkey->id]))->assertUnprocessable();

    $this->assertModelExists($passkey);
});

it('returns 403 for another accounts passkey even with a matching proven grant', function (): void {
    $passkey = createPasskey(User::factory()->create(), 'Other Account Key');
    AuthenticationSession::startOperation($this->user, 'delete_passkey', (string) $passkey->id);
    AuthenticationSession::proveOperation($this->user, 'delete_passkey', (string) $passkey->id);
    IdentityConfirmation::markConfirmed();

    $this->deleteJson(route('passkey.destroy', ['passkey' => $passkey->id]))->assertForbidden();

    $this->assertModelExists($passkey);
});

it('rejects a direct delete-passkey request when only the generic window is confirmed, never a delete_passkey grant', function (): void {
    $passkey = createPasskey($this->user, 'Direct Route Target');

    $this->postJson(route('password.confirm.store'), ['password' => 'password'])
        ->assertNoContent();

    $this->deleteJson(route('passkey.destroy', ['passkey' => $passkey->id]))
        ->assertUnprocessable();

    expect(Passkey::find($passkey->id))->not->toBeNull();
});

it('allows a direct delete-passkey request once a matching delete_passkey grant is proven', function (): void {
    $passkey = createPasskey($this->user, 'Direct Route Target');

    AuthenticationSession::startOperation($this->user, 'delete_passkey', (string) $passkey->id);
    AuthenticationSession::proveOperation($this->user, 'delete_passkey', (string) $passkey->id);
    IdentityConfirmation::markConfirmed();

    $this->deleteJson(route('passkey.destroy', ['passkey' => $passkey->id]))
        ->assertOk();

    expect(Passkey::find($passkey->id))->toBeNull();
});

it('rejects a direct delete-passkey request when the proven grant targets a different passkey', function (): void {
    $target = createPasskey($this->user, 'Not The Target');
    $decoy = createPasskey($this->user, 'Proven For This One');

    AuthenticationSession::startOperation($this->user, 'delete_passkey', (string) $decoy->id);
    AuthenticationSession::proveOperation($this->user, 'delete_passkey', (string) $decoy->id);
    IdentityConfirmation::markConfirmed();

    $this->deleteJson(route('passkey.destroy', ['passkey' => $target->id]))
        ->assertUnprocessable();

    expect(Passkey::find($target->id))->not->toBeNull();
});

it('spends a delete_passkey grant on first use, so a replayed request against a different passkey fails', function (): void {
    $first = createPasskey($this->user, 'First');
    $second = createPasskey($this->user, 'Second');

    AuthenticationSession::startOperation($this->user, 'delete_passkey', (string) $first->id);
    AuthenticationSession::proveOperation($this->user, 'delete_passkey', (string) $first->id);
    IdentityConfirmation::markConfirmed();

    $this->deleteJson(route('passkey.destroy', ['passkey' => $first->id]))->assertOk();

    $this->deleteJson(route('passkey.destroy', ['passkey' => $second->id]))
        ->assertUnprocessable();

    expect(Passkey::find($second->id))->not->toBeNull();
});

it('rejects a direct add-passkey request when only the generic window is confirmed, never an add_passkey grant', function (): void {
    $this->postJson(route('password.confirm.store'), ['password' => 'password'])
        ->assertNoContent();

    $this->postJson(route('passkey.store'), ['name' => 'Attacker Device'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('identity');

    expect($this->user->passkeys()->count())->toBe(0);
});

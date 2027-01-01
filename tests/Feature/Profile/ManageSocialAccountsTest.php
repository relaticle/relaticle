<?php

declare(strict_types=1);

use App\Actions\Auth\UnlinkSocialAccount;
use App\Enums\SocialiteProvider;
use App\Models\User;
use App\Models\UserSocialAccount;
use App\Notifications\Auth\SignInAccountChanged;
use App\Support\Auth\AuthenticationSession;
use App\Support\Auth\IdentityConfirmation;
use App\Web\Account\Controllers\IdentityCheckController;
use App\Web\Account\Controllers\SocialAccountController;
use App\Web\Account\Presenters\IdentityProps;
use App\Web\Account\ViewModels\SecurityViewModel;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Laravel\Socialite\Facades\Socialite;

mutates(
    SocialAccountController::class,
    UnlinkSocialAccount::class,
    SignInAccountChanged::class,
    SecurityViewModel::class,
    IdentityProps::class,
    IdentityCheckController::class,
);

beforeEach(function (): void {
    Notification::fake();
    $this->user = User::factory()->withWorkspace()->create(['email' => 'maya@agency.test']);
    $this->actingAs($this->user);
    AuthenticationSession::markComplete($this->user);
    session()->forget('auth.password_confirmed_at');

    $this->security = route('app.settings.security', $this->user->currentWorkspace);
    $this->prove = fn (string $change, ?string $target = null, array $proof = ['password' => 'password']): TestResponse => $this->postJson(route('app.frame.account.identity.store', $this->user->currentWorkspace), ['change' => $change, 'target' => $target, ...$proof]);
    $this->disconnect = fn (UserSocialAccount $account): TestResponse => $this->delete(route('app.frame.account.sign-in-accounts.destroy', [$this->user->currentWorkspace, $account->id]));
    $this->accounts = fn (Closure $assert): TestResponse => $this->get($this->security)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $assert($page));
});

function signInAccount(User $user, string $id, ?string $email = null, SocialiteProvider $provider = SocialiteProvider::GOOGLE): UserSocialAccount
{
    return $user->socialAccounts()->create(['provider_name' => $provider->value, 'provider_id' => $id, 'email' => $email]);
}

it('lists only the accounts that open this member', function (): void {
    signInAccount($this->user, 'mine', 'maya@gmail.com');
    signInAccount($this->user, 'old', provider: SocialiteProvider::MICROSOFT);
    $this->user->socialAccounts()->create(['provider_name' => 'github', 'provider_id' => 'legacy', 'email' => 'maya@legacy.test']);
    signInAccount(User::factory()->create(), 'theirs', 'someone@gmail.com');

    ($this->accounts)(fn (AssertableInertia $page): AssertableInertia => $page
        ->has('accounts', 2)
        ->where('accounts.0.address', 'maya@gmail.com')
        ->where('accounts.1.address', null)
        ->where('accounts.1.provider', 'Microsoft'));
});

it('opens the provider only after the member confirms who they are', function (): void {
    $this->get(route('auth.socialite.link.redirect', ['provider' => 'google']))->assertRedirect(route('password.confirm'));

    ($this->prove)('link_account', proof: ['password' => 'wrong'])->assertJsonValidationErrorFor('password');
    $this->get(route('auth.socialite.link.redirect', ['provider' => 'google']))->assertRedirect(route('password.confirm'));

    ($this->prove)('link_account')->assertExactJson(['isProven' => true]);
    expect($this->get(route('auth.socialite.link.redirect', ['provider' => 'google']))->assertRedirect()->headers->get('Location'))
        ->not->toBe(route('password.confirm'));
});

it('returns to security with the outcome after the provider', function (string $providerId, string $title, int $connected): void {
    signInAccount(User::factory()->create(), 'taken', 'maya@gmail.com');
    IdentityConfirmation::markConfirmed();
    $this->get(route('auth.socialite.link.redirect', ['provider' => 'google']));
    Socialite::fake('google', makeSocialiteUser($providerId, 'Maya', 'maya@gmail.com'));

    $this->get(route('auth.socialite.link.callback', ['provider' => 'google', 'code' => 'accepted']))
        ->assertRedirect(route('app.settings.security', $this->user->currentWorkspace));

    FilamentNotification::assertNotified($title);
    expect($this->user->socialAccounts()->count())->toBe($connected);
})->with([
    'connected' => ['fresh', fn (): string => __('auth.link.suggestion.connected', ['email' => 'maya@gmail.com']), 1],
    'belongs to someone else' => ['taken', fn (): string => __('auth.link.failed_title'), 0],
]);

it('disconnects an account so it no longer signs in', function (): void {
    $account = signInAccount($this->user, 'gone', 'maya@agency.test');

    ($this->prove)('unlink_provider', $account->id)->assertExactJson(['isProven' => true]);
    ($this->disconnect)($account)->assertInertiaFlash('toast.title', __('profile.notifications.sign_in_account_disconnected'));

    expect($this->user->socialAccounts()->count())->toBe(0);

    auth('web')->logout();
    Socialite::fake('google', makeSocialiteUser('gone', 'Maya', 'maya@agency.test'));
    $this->get(route('auth.socialite.callback', ['provider' => 'google', 'code' => 'accepted']));
    $this->assertGuest('web');
});

it('keeps the account when the password is wrong', function (): void {
    $account = signInAccount($this->user, 'kept');

    ($this->prove)('unlink_provider', $account->id, ['password' => 'wrong'])->assertJsonValidationErrorFor('password');
    ($this->disconnect)($account)->assertSessionHasErrors('identity');

    $this->assertModelExists($account);
});

it('never removes the last way to sign in', function (): void {
    $this->user->forceFill(['password' => null])->save();
    $first = signInAccount($this->user, 'first');
    $second = signInAccount($this->user, 'second');
    $prove = function (UserSocialAccount $account): void {
        AuthenticationSession::startOperation($this->user, 'unlink_provider', $account->id);
        AuthenticationSession::proveOperation($this->user, 'unlink_provider', $account->id);
    };

    ($this->accounts)(fn (AssertableInertia $page): AssertableInertia => $page->where('accounts.0.canLeave', true)->where('accounts.1.canLeave', true));
    $prove($first);
    ($this->disconnect)($first)->assertSessionHasNoErrors();
    ($this->accounts)(fn (AssertableInertia $page): AssertableInertia => $page->has('accounts', 1)->where('accounts.0.canLeave', false));

    $prove($second);
    ($this->disconnect)($second)->assertSessionHasErrors();

    expect($this->user->socialAccounts()->pluck('provider_id')->all())->toBe(['second']);
});

it('offers to disconnect once the member sets a password', function (): void {
    $this->user->forceFill(['password' => null])->save();
    signInAccount($this->user, 'only');
    ($this->accounts)(fn (AssertableInertia $page): AssertableInertia => $page->where('accounts.0.canLeave', false));

    AuthenticationSession::startOperation($this->user, 'set_password', null);
    AuthenticationSession::proveOperation($this->user, 'set_password', null);
    $this->put(route('app.frame.account.password.update', $this->user->currentWorkspace), ['password' => 'a-first-password-1', 'password_confirmation' => 'a-first-password-1'])
        ->assertSessionHasNoErrors();

    ($this->accounts)(fn (AssertableInertia $page): AssertableInertia => $page->where('accounts.0.canLeave', true));
});

it('does not count an account of a provider that is switched off', function (): void {
    $this->user->forceFill(['password' => null])->save();
    signInAccount($this->user, 'google-id');
    signInAccount($this->user, 'microsoft-id', provider: SocialiteProvider::MICROSOFT);
    config(['services.microsoft.client_id' => null]);

    ($this->accounts)(fn (AssertableInertia $page): AssertableInertia => $page->has('accounts', 1)->where('accounts.0.canLeave', false));
});

it('confirms with whichever provider the member still has', function (): void {
    $this->user->forceFill(['password' => null])->save();
    $lost = signInAccount($this->user, 'lost');
    signInAccount($this->user, 'kept', provider: SocialiteProvider::MICROSOFT);
    config(['services.microsoft.client_id' => 'x']);

    $this->get($this->security)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('identity.providers.0.label', 'Continue with Google')
        ->where('identity.providers.1.label', 'Continue with Microsoft'));
    ($this->prove)('unlink_provider', $lost->id, ['provider' => 'microsoft'])
        ->assertExactJson(['url' => route('auth.socialite.confirm.redirect', ['provider' => 'microsoft'])]);
});

it('refuses the disconnect when another tab took over the confirmation', function (): void {
    $account = signInAccount($this->user, 'still-here');
    ($this->prove)('unlink_provider', $account->id)->assertExactJson(['isProven' => true]);
    AuthenticationSession::startOperation($this->user, 'add_passkey', null);

    ($this->disconnect)($account)->assertSessionHasErrors('identity');

    $this->assertModelExists($account);
});

it('emails the owner when an account is connected or disconnected', function (): void {
    $connect = function (): void {
        IdentityConfirmation::markConfirmed();
        $this->get(route('auth.socialite.link.redirect', ['provider' => 'google']));
        Socialite::fake('google', makeSocialiteUser('new', 'Maya', 'maya@gmail.com'));
        $this->get(route('auth.socialite.link.callback', ['provider' => 'google', 'code' => 'accepted']));
    };

    $connect();
    $connect();
    Notification::assertSentToTimes($this->user, SignInAccountChanged::class, 1);
    Notification::assertSentTo($this->user, SignInAccountChanged::class, fn (SignInAccountChanged $mail): bool => str_contains((string) $mail->toMail($this->user)->render(), 'maya@gmail.com'));

    $account = $this->user->socialAccounts()->sole();
    ($this->prove)('unlink_provider', $account->id)->assertOk();
    ($this->disconnect)($account)->assertSessionHasNoErrors();
    Notification::assertSentToTimes($this->user, SignInAccountChanged::class, 2);
});

it('connects and disconnects even when the owner cannot be emailed', function (): void {
    Notification::shouldReceive('send')->twice()->andThrow(new RuntimeException('The queue is down.'));
    IdentityConfirmation::markConfirmed();
    $this->get(route('auth.socialite.link.redirect', ['provider' => 'google']));
    Socialite::fake('google', makeSocialiteUser('fresh', 'Maya', 'maya@gmail.com'));

    $this->get(route('auth.socialite.link.callback', ['provider' => 'google', 'code' => 'accepted']))
        ->assertRedirect(route('app.settings.security', $this->user->currentWorkspace));
    expect($this->user->socialAccounts()->count())->toBe(1);

    $account = $this->user->socialAccounts()->sole();
    ($this->prove)('unlink_provider', $account->id)->assertOk();
    ($this->disconnect)($account)->assertSessionHasNoErrors();
    expect($this->user->socialAccounts()->count())->toBe(0);
});

it('keeps the account when nobody confirmed the disconnect', function (): void {
    signInAccount($this->user, 'first');
    $unconfirmed = signInAccount($this->user, 'second');

    expect(fn () => resolve(UnlinkSocialAccount::class)->execute($this->user, $unconfirmed))->toThrow(ValidationException::class)
        ->and($unconfirmed->fresh())->not->toBeNull();
    Notification::assertNothingSent();
});

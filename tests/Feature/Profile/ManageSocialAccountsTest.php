<?php

declare(strict_types=1);

use App\Actions\Auth\UnlinkSocialAccount;
use App\Enums\SocialiteProvider;
use App\Filament\Pages\Security;
use App\Livewire\App\Profile\ManageSocialAccounts;
use App\Livewire\App\Profile\UpdatePassword;
use App\Models\User;
use App\Models\UserSocialAccount;
use App\Notifications\Auth\SignInAccountChanged;
use App\Support\Auth\AuthenticationSession;
use App\Support\Auth\IdentityConfirmation;
use Filament\Facades\Filament;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpKernel\Exception\HttpException;

mutates(ManageSocialAccounts::class, UnlinkSocialAccount::class, SignInAccountChanged::class);

beforeEach(function (): void {
    Notification::fake();
    $this->user = User::factory()->withWorkspace()->create(['email' => 'maya@agency.test']);
    $this->actingAs($this->user);
    Filament::setTenant($this->user->currentWorkspace);
    session()->forget('auth.password_confirmed_at');
});

function signInAccount(User $user, string $id, ?string $email = null, SocialiteProvider $provider = SocialiteProvider::GOOGLE): UserSocialAccount
{
    return $user->socialAccounts()->create(['provider_name' => $provider->value, 'provider_id' => $id, 'email' => $email]);
}

it('lists only the accounts that open this user', function (): void {
    signInAccount($this->user, 'mine', 'maya@gmail.com');
    signInAccount($this->user, 'old', provider: SocialiteProvider::MICROSOFT);
    signInAccount(User::factory()->create(), 'theirs', 'someone@gmail.com');

    livewire(ManageSocialAccounts::class)
        ->assertSee('maya@gmail.com')
        ->assertSee(__('profile.sections.sign_in_accounts.address_unknown'))
        ->assertDontSee('someone@gmail.com');
});

it('leaves out an account whose provider can no longer sign anyone in', function (): void {
    signInAccount($this->user, 'mine', 'maya@gmail.com');
    $this->user->socialAccounts()->create(['provider_name' => 'github', 'provider_id' => 'legacy', 'email' => 'maya@legacy.test']);

    livewire(ManageSocialAccounts::class)->assertSee('maya@gmail.com')->assertDontSee('maya@legacy.test');
});

it('opens the provider only after the person confirms who they are', function (): void {
    livewire(ManageSocialAccounts::class)
        ->callAction('connectAccount', ['password' => 'wrong'], ['provider' => 'google'])
        ->assertHasActionErrors(['password'])
        ->assertNoRedirect()
        ->unmountAction()
        ->callAction('connectAccount', ['password' => 'password'], ['provider' => 'google'])
        ->assertRedirect(route('auth.socialite.link.redirect', ['provider' => 'google']));
});

it('returns to security with the outcome after the provider', function (string $providerId, string $title, int $connected): void {
    signInAccount(User::factory()->create(), 'taken', 'maya@gmail.com');
    IdentityConfirmation::markConfirmed();
    $this->get(route('auth.socialite.link.redirect', ['provider' => 'google']));
    Socialite::fake('google', makeSocialiteUser($providerId, 'Maya', 'maya@gmail.com'));

    $this->get(route('auth.socialite.link.callback', ['provider' => 'google', 'code' => 'accepted']))
        ->assertRedirect(Security::getUrl(['tenant' => $this->user->currentWorkspace], panel: 'app'));

    FilamentNotification::assertNotified($title);
    expect($this->user->socialAccounts()->count())->toBe($connected);
})->with([
    'connected' => ['fresh', fn (): string => __('auth.link.suggestion.connected', ['email' => 'maya@gmail.com']), 1],
    'belongs to someone else' => ['taken', fn (): string => __('auth.link.failed_title'), 0],
]);

it('disconnects an account so it no longer signs in', function (): void {
    $account = signInAccount($this->user, 'gone', 'maya@agency.test');

    livewire(ManageSocialAccounts::class)
        ->callAction('disconnectAccount', ['password' => 'password'], ['accountId' => $account->id])
        ->assertHasNoActionErrors()
        ->assertDontSee(__('profile.sections.sign_in_accounts.disconnect'));

    expect($this->user->socialAccounts()->count())->toBe(0);

    auth('web')->logout();
    Socialite::fake('google', makeSocialiteUser('gone', 'Maya', 'maya@agency.test'));
    $this->get(route('auth.socialite.callback', ['provider' => 'google', 'code' => 'accepted']));
    $this->assertGuest('web');
});

it('names the account it is about to disconnect', function (?string $email, string $named): void {
    $this->travelTo('2026-11-19 10:00:00');
    $account = signInAccount($this->user, 'g-1', $email);

    livewire(ManageSocialAccounts::class)
        ->mountAction('disconnectAccount', ['accountId' => $account->id])
        ->assertMountedActionModalSee($named);
})->with([
    'stored address' => ['maya@gmail.com', 'maya@gmail.com'],
    'no stored address' => [null, 'November 19, 2026'],
]);

it('keeps the account when the password is wrong', function (): void {
    $account = signInAccount($this->user, 'kept');

    livewire(ManageSocialAccounts::class)
        ->callAction('disconnectAccount', ['password' => 'wrong'], ['accountId' => $account->id])
        ->assertHasActionErrors(['password']);

    expect($account->fresh())->not->toBeNull();
});

it('never removes the last way to sign in', function (): void {
    $this->user->forceFill(['password' => null])->save();
    $first = signInAccount($this->user, 'first');
    $second = signInAccount($this->user, 'second');
    $disconnect = function (UserSocialAccount $account): void {
        AuthenticationSession::startOperation($this->user, 'unlink_provider', $account->id);
        IdentityConfirmation::confirmOperation($this->user, ['operation' => 'unlink_provider', 'target_id' => $account->id]);
        resolve(UnlinkSocialAccount::class)->execute($this->user, $account);
    };

    livewire(ManageSocialAccounts::class)->assertDontSee(__('profile.sections.sign_in_accounts.only_method'));
    $disconnect($first);
    livewire(ManageSocialAccounts::class)
        ->assertSee(__('profile.sections.sign_in_accounts.only_method'))
        ->assertDontSee(__('profile.sections.sign_in_accounts.disconnect'));

    expect(fn () => $disconnect($second))->toThrow(__('auth.link.last_method'))
        ->and($this->user->socialAccounts()->pluck('provider_id')->all())->toBe(['second']);
});

it('offers to disconnect as soon as another part of the page adds a way to sign in', function (): void {
    $this->user->forceFill(['password' => null])->save();
    signInAccount($this->user, 'only');
    $accounts = livewire(ManageSocialAccounts::class)->assertSee(__('profile.sections.sign_in_accounts.only_method'));

    $password = livewire(UpdatePassword::class)
        ->fillForm(['password' => 'a-first-password-1', 'password_confirmation' => 'a-first-password-1'])
        ->mountAction('save');
    AuthenticationSession::proveOperation($this->user, 'set_password', null);
    $password->callMountedAction()->assertDispatched('sign-in-methods:changed');

    $accounts->dispatch('sign-in-methods:changed')
        ->assertDontSee(__('profile.sections.sign_in_accounts.only_method'))
        ->assertSee(__('profile.sections.sign_in_accounts.disconnect'));
});

it('does not count an account of a provider that is switched off', function (): void {
    $this->user->forceFill(['password' => null])->save();
    signInAccount($this->user, 'google-id');
    signInAccount($this->user, 'microsoft-id', provider: SocialiteProvider::MICROSOFT);
    config(['services.microsoft.client_id' => null]);

    livewire(ManageSocialAccounts::class)->assertSee(__('profile.sections.sign_in_accounts.only_method'));
});

it('refuses an account that belongs to someone else', function (): void {
    $theirs = signInAccount(User::factory()->create(), 'theirs');

    livewire(ManageSocialAccounts::class)
        ->callAction('disconnectAccount', ['password' => 'password'], ['accountId' => $theirs->id]);

    expect($theirs->fresh())->not->toBeNull();

    AuthenticationSession::startOperation($this->user, 'unlink_provider', $theirs->id);
    IdentityConfirmation::confirmOperation($this->user, ['operation' => 'unlink_provider', 'target_id' => $theirs->id]);
    expect(fn () => resolve(UnlinkSocialAccount::class)->execute($this->user, $theirs))->toThrow(HttpException::class);
});

it('confirms with whichever provider the person still has', function (): void {
    $this->user->forceFill(['password' => null])->save();
    $lost = signInAccount($this->user, 'lost');
    signInAccount($this->user, 'kept', provider: SocialiteProvider::MICROSOFT);
    config(['services.microsoft.client_id' => 'x']);

    $component = livewire(ManageSocialAccounts::class)->mountAction('disconnectAccount', ['accountId' => $lost->id]);
    $component->assertMountedActionModalSee(['Continue with Google', 'Continue with Microsoft']);
    $component->mountAction('confirmWithMicrosoft')
        ->assertRedirect(route('auth.socialite.confirm.redirect', ['provider' => 'microsoft']));

    $this->get(route('password.confirm'))->assertSee(['Continue with Google', 'Continue with Microsoft']);
});

it('says so when another tab took over the confirmation', function (): void {
    $account = signInAccount($this->user, 'still-here');
    $component = livewire(ManageSocialAccounts::class)->mountAction('disconnectAccount', ['accountId' => $account->id]);
    AuthenticationSession::startOperation($this->user, 'add_passkey', null);

    $component->setActionData(['password' => 'password'])->callMountedAction();

    FilamentNotification::assertNotified(__('auth.confirm.required'));
    expect($account->fresh())->not->toBeNull();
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

    livewire(ManageSocialAccounts::class)
        ->callAction('disconnectAccount', ['password' => 'password'], ['accountId' => $this->user->socialAccounts()->sole()->id]);
    Notification::assertSentToTimes($this->user, SignInAccountChanged::class, 2);
});

it('connects and disconnects even when the owner cannot be emailed', function (): void {
    Notification::shouldReceive('send')->twice()->andThrow(new RuntimeException('The queue is down.'));
    IdentityConfirmation::markConfirmed();
    $this->get(route('auth.socialite.link.redirect', ['provider' => 'google']));
    Socialite::fake('google', makeSocialiteUser('fresh', 'Maya', 'maya@gmail.com'));

    $this->get(route('auth.socialite.link.callback', ['provider' => 'google', 'code' => 'accepted']))
        ->assertRedirect(Security::getUrl(['tenant' => $this->user->currentWorkspace], panel: 'app'));
    expect($this->user->socialAccounts()->count())->toBe(1);

    livewire(ManageSocialAccounts::class)
        ->callAction('disconnectAccount', ['password' => 'password'], ['accountId' => $this->user->socialAccounts()->sole()->id]);
    expect($this->user->socialAccounts()->count())->toBe(0);
});

it('keeps the account when nobody confirmed the disconnect', function (): void {
    signInAccount($this->user, 'first');
    $unconfirmed = signInAccount($this->user, 'second');

    expect(fn () => resolve(UnlinkSocialAccount::class)->execute($this->user, $unconfirmed))->toThrow(ValidationException::class)
        ->and($unconfirmed->fresh())->not->toBeNull();
    Notification::assertNothingSent();
});

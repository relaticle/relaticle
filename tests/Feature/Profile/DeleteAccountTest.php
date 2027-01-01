<?php

declare(strict_types=1);

use App\Actions\Jetstream\ScheduleUserDeletion;
use App\Enums\SocialiteProvider;
use App\Features\AccountDeletion;
use App\Models\User;
use App\Models\UserSocialAccount;
use App\Notifications\UserDeletionScheduledNotification;
use App\Support\Auth\AuthenticationSession;
use App\Support\Auth\IdentityConfirmation;
use App\Web\Account\Controllers\AccountController;
use App\Web\Account\Controllers\IdentityCheckController;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Laravel\Pennant\Feature;
use Laravel\Socialite\Facades\Socialite;

mutates(AccountController::class, IdentityCheckController::class, ScheduleUserDeletion::class, User::class, IdentityConfirmation::class);

beforeEach(function (): void {
    Feature::define(AccountDeletion::class, true);
    Notification::fake();
});

function signInForDeletion(User $user): void
{
    test()->actingAs($user);
    AuthenticationSession::markComplete($user);
}

function proveForDeletion(User $user, array $proof): TestResponse
{
    return test()->postJson(route('app.frame.account.identity.store', $user->personalWorkspace()), ['change' => 'delete_account', ...$proof]);
}

function deleteAccountOf(User $user, string $typed): TestResponse
{
    return test()->deleteJson(route('app.frame.account.destroy', $user->personalWorkspace()), ['confirm_email' => $typed]);
}

function googleAccountFor(User $user, string $id): void
{
    UserSocialAccount::factory()->create(['user_id' => $user->id, 'provider_name' => SocialiteProvider::GOOGLE->value, 'provider_id' => $id]);
}

test('schedules deletion after its own proof and the typed account email, and tells the owner', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create(['email' => 'owner@example.com']);
    signInForDeletion($user);

    proveForDeletion($user, ['password' => 'password'])->assertExactJson(['isProven' => true]);
    deleteAccountOf($user, '  OWNER@Example.com  ')->assertRedirect(route('app.login'));

    expect($user->refresh()->scheduled_deletion_at)->not->toBeNull();
    Notification::assertSentTo($user, UserDeletionScheduledNotification::class);
    $this->assertGuest('web');
});

test('a recent proof for something else never schedules a deletion', function (int $age): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    signInForDeletion($user);
    session()->put('auth.password_confirmed_at', time() - $age);

    deleteAccountOf($user, $user->email)->assertJsonValidationErrorFor('identity');

    expect($user->refresh()->scheduled_deletion_at)->toBeNull()
        ->and($user->personalWorkspace()->scheduled_deletion_at)->toBeNull();
    Notification::assertNothingSent();
})->with(['just now' => 0, 'a minute ago' => 60]);

test('a wrong password proves nothing and schedules nothing', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    signInForDeletion($user);

    proveForDeletion($user, ['password' => 'wrong-password'])->assertJsonValidationErrorFor('password');
    deleteAccountOf($user, $user->email)->assertJsonValidationErrorFor('identity');

    expect($user->refresh()->scheduled_deletion_at)->toBeNull();
});

test('deletion is blocked until the account email is typed', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    signInForDeletion($user);
    proveForDeletion($user, ['password' => 'password']);

    deleteAccountOf($user, 'wrong@example.com')->assertJsonValidationErrorFor('confirm_email');

    expect($user->refresh()->scheduled_deletion_at)->toBeNull();
});

test('a member who only signs in with a provider deletes after proving it through that provider', function (): void {
    $user = User::factory()->withPersonalWorkspace()->socialOnly()->create();
    signInForDeletion($user);
    googleAccountFor($user, 'confirmed-google-id');

    deleteAccountOf($user, $user->email)->assertJsonValidationErrorFor('identity');
    $url = proveForDeletion($user, ['provider' => 'google'])->assertOk()->json('url');
    $this->get($url)->assertRedirect();
    Socialite::fake('google', makeSocialiteUser('confirmed-google-id', $user->name, $user->email));
    $this->get(route('auth.socialite.confirm.callback', ['provider' => 'google', 'code' => 'accepted']))->assertRedirect();
    $this->travel(10)->seconds();

    deleteAccountOf($user, $user->email)->assertRedirect(route('app.login'));

    expect($user->refresh()->scheduled_deletion_at)->not->toBeNull();
});

test('another account of the provider does not prove a pending deletion', function (): void {
    $user = User::factory()->withPersonalWorkspace()->socialOnly()->create();
    signInForDeletion($user);
    googleAccountFor($user, 'the-real-linked-id');

    $url = proveForDeletion($user, ['provider' => 'google'])->json('url');
    $this->get($url)->assertRedirect();
    Socialite::fake('google', makeSocialiteUser('a-different-id', $user->name, $user->email));
    $this->get(route('auth.socialite.confirm.callback', ['provider' => 'google', 'code' => 'accepted']))->assertRedirect();

    expect(session('auth.password_confirmed_at'))->toBeNull();
    deleteAccountOf($user, $user->email)->assertJsonValidationErrorFor('identity');
    expect($user->refresh()->scheduled_deletion_at)->toBeNull();
});

test('the deletion page states the configured grace period', function (): void {
    config(['relaticle.deletion.grace_period_days' => 14]);
    $user = User::factory()->withPersonalWorkspace()->create();
    signInForDeletion($user);

    expect($this->get(route('app.settings.profile', $user->personalWorkspace()))->inertiaProps('graceDays'))->toBe(14);
});

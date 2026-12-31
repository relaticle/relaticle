<?php

declare(strict_types=1);

use App\Enums\SocialiteProvider;
use App\Enums\WorkspaceRole;
use App\Features\AccountDeletion;
use App\Models\User;
use App\Models\UserSocialAccount;
use App\Notifications\Auth\VerifyEmailChange;
use App\Support\Auth\AuthenticationSession;
use App\Web\Account\Controllers\AccountController;
use App\Web\Account\Controllers\EmailChangeController;
use App\Web\Account\Controllers\ProfileController;
use App\Web\Account\Controllers\ProfilePhotoController;
use App\Web\Account\Presenters\EmailChangeText;
use App\Web\Account\Presenters\ProfileChoices;
use App\Web\Account\ViewModels\ProfileViewModel;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Laravel\Pennant\Feature;
use Laravel\Socialite\Facades\Socialite;

mutates(AccountController::class, EmailChangeController::class, EmailChangeText::class, ProfileChoices::class, ProfileController::class, ProfilePhotoController::class, ProfileViewModel::class);

beforeEach(function (): void {
    Notification::fake();
    Storage::fake('public');
    Feature::define(AccountDeletion::class, true);

    $this->user = User::factory()->withWorkspace()->create(['name' => 'Ada Lovelace', 'email' => 'ada@example.com', 'timezone' => 'Europe/Berlin', 'locale' => null]);
    $this->workspace = $this->user->currentWorkspace;
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $this->actingAs($this->user);
    Filament::setCurrentPanel('app');
    $this->page = "/app/{$this->workspace->slug}/settings/profile";
    $this->account = "/app/{$this->workspace->slug}/frame/account";
    $this->save = fn (array $changes): TestResponse => $this->from($this->page)->put("{$this->account}/profile", [...$this->user->fresh()->only(['name', 'email', 'timezone', 'locale']), ...$changes]);
    $this->prove = fn (string $change, ?string $target = null): TestResponse => $this->postJson("{$this->account}/identity", ['change' => $change, 'target' => $target, 'password' => 'password']);
});

it('shows the member what is saved', function (): void {
    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('Account/Profile')
        ->where('profile', ['name' => 'Ada Lovelace', 'email' => 'ada@example.com', 'timezone' => 'Europe/Berlin', 'locale' => null, 'photo' => null])
        ->where('timezones', fn ($zones): bool => preg_match('~^Europe/Berlin \(UTC\+0[12]:00\)$~', (string) $zones['Europe/Berlin']) === 1)
        ->where('locales.de', 'Deutsch')
        ->where('graceDays', config('relaticle.deletion.grace_period_days')));
});

it('saves the name and the timezone, and clears the timezone again', function (): void {
    ($this->save)(['name' => 'Ada King', 'timezone' => 'Asia/Tokyo'])->assertRedirect($this->page)->assertInertiaFlash('toast.title', 'Saved');
    expect($this->user->fresh()->only(['name', 'timezone', 'email']))->toBe(['name' => 'Ada King', 'timezone' => 'Asia/Tokyo', 'email' => 'ada@example.com']);

    ($this->save)(['timezone' => null])->assertInertiaFlash('toast.title', 'Saved');
    expect($this->user->fresh()->timezone)->toBeNull();
});

it('refuses what the profile cannot hold', function (array $changes, string $field): void {
    User::factory()->create(['email' => 'taken@example.com']);

    $this->putJson("{$this->account}/profile", ['name' => 'Ada Lovelace', 'email' => 'ada@example.com', 'timezone' => 'Europe/Berlin', 'locale' => null, ...$changes])->assertJsonValidationErrorFor($field);

    expect($this->user->fresh()->only(['name', 'email', 'timezone', 'locale', 'profile_photo_path']))
        ->toBe(['name' => 'Ada Lovelace', 'email' => 'ada@example.com', 'timezone' => 'Europe/Berlin', 'locale' => null, 'profile_photo_path' => null])
        ->and(Storage::disk('public')->allFiles())->toBe([]);
})->with([
    'no name' => [['name' => ''], 'name'],
    'a link in the name, with a photo' => [fn (): array => ['name' => 'See https://evil.test', 'photo' => UploadedFile::fake()->image('me.png')], 'name'],
    'an email in use, in other letters' => [['email' => 'Taken@Example.com '], 'email'],
    'no email' => [['email' => 'ada'], 'email'],
    'a place that has no time' => [['timezone' => 'Moon/Base'], 'timezone'],
    'a language the app does not speak' => [['locale' => 'xx'], 'locale'],
    'a drawing with code in it' => [fn (): array => ['photo' => UploadedFile::fake()->createWithContent('me.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>1</script></svg>')], 'photo'],
    'a photo over 12 MB' => [fn (): array => ['photo' => UploadedFile::fake()->image('me.png')->size(12289)], 'photo'],
]);

it('speaks a new language in a new document', function (): void {
    ($this->save)(['locale' => 'de'])->assertRedirect($this->page);
    $this->withHeaders(['X-Inertia' => 'true'])->from($this->page)->put("{$this->account}/profile", ['name' => 'Ada', 'email' => 'ada@example.com', 'locale' => 'en'])
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', $this->page);

    expect($this->user->fresh()->locale)->toBe('en');
});

it('saves, shows and removes a photo', function (): void {
    ($this->save)(['photo' => UploadedFile::fake()->image('me.png')])->assertInertiaFlash('toast.title', 'Saved');
    $path = $this->user->fresh()->profile_photo_path;
    Storage::disk('public')->assertExists($path);

    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('profile.photo', fn (string $url): bool => str_ends_with($url, $path)));

    $this->delete("{$this->account}/photo")->assertInertiaFlash('toast.status', 'success');
    Storage::disk('public')->assertMissing($path);
    expect($this->user->fresh()->profile_photo_path)->toBeNull();
});

it('saves the rest at once and changes the email only through its own link', function (): void {
    UserSocialAccount::factory()->create(['user_id' => $this->user->id, 'provider_name' => SocialiteProvider::GOOGLE->value, 'email' => 'ada@gmail.com']);

    ($this->save)(['name' => 'Ada King', 'email' => ' Ada.New@Example.com'])
        ->assertInertiaFlash('emailChange.email', 'ada.new@example.com')
        ->assertInertiaFlash('emailChange.isNewLanguage', false);
    expect(session('inertia.flash_data.emailChange.text'))->toContain('ada.new@example.com', 'ada@gmail.com')
        ->and($this->user->fresh()->only(['name', 'email']))->toBe(['name' => 'Ada King', 'email' => 'ada@example.com']);

    $this->postJson("{$this->account}/email", ['email' => 'ada.new@example.com'])->assertJsonValidationErrorFor('identity');
    ($this->prove)('change_email', 'other@example.com')->assertOk();
    $this->postJson("{$this->account}/email", ['email' => 'ada.new@example.com'])->assertJsonValidationErrorFor('identity');
    Notification::assertNothingSent();

    ($this->prove)('change_email', 'Ada.New@example.com')->assertOk();
    $this->from($this->page)->post("{$this->account}/email", ['email' => 'Ada.New@example.com'])->assertRedirect($this->page);

    Notification::assertSentOnDemand(VerifyEmailChange::class, fn (VerifyEmailChange $notification, array $channels, object $to): bool => $to->routes['mail'] === 'ada.new@example.com');
    expect($this->user->fresh()->email)->toBe('ada@example.com');
});

it('tells a member who saves too often to wait and keeps the typed values', function (): void {
    foreach (range(1, 5) as $attempt) {
        ($this->save)(['name' => "Ada {$attempt}"])->assertSessionHasNoErrors();
    }

    ($this->save)(['name' => 'Ada 6'])->assertStatus(303)->assertSessionHasErrors('throttled');
    expect($this->user->fresh()->name)->toBe('Ada 5');
});

it('deletes the account only with a proof and the typed email', function (): void {
    $this->deleteJson($this->account, ['confirm_email' => 'ada@example.com'])->assertJsonValidationErrorFor('identity');
    ($this->prove)('delete_account')->assertOk();
    $this->deleteJson($this->account, ['confirm_email' => 'eve@example.com'])->assertJsonValidationErrorFor('confirm_email');
    expect($this->user->fresh()->scheduled_deletion_at)->toBeNull();

    $this->delete($this->account, ['confirm_email' => ' ADA@example.com'])->assertRedirect(Filament::getLoginUrl());

    expect($this->user->fresh()->scheduled_deletion_at)->not->toBeNull();
    $this->assertGuest('web');
});

it('says why the owner of a shared workspace cannot leave', function (): void {
    $this->workspace->users()->attach(User::factory()->create(), ['role' => WorkspaceRole::Member->value]);
    ($this->prove)('delete_account')->assertOk();

    $this->delete($this->account, ['confirm_email' => 'ada@example.com'])
        ->assertInertiaFlash('toast.status', 'danger');

    expect(session('inertia.flash_data.toast.body'))->toContain($this->workspace->name)
        ->and($this->user->fresh()->scheduled_deletion_at)->toBeNull();
    $this->assertAuthenticated('web');
});

it('neither offers nor takes a deletion while it is switched off', function (): void {
    Feature::define(AccountDeletion::class, false);
    AuthenticationSession::startOperation($this->user, 'delete_account', null);
    AuthenticationSession::proveOperation($this->user, 'delete_account', null);

    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('graceDays', null));
    $this->delete($this->account, ['confirm_email' => 'ada@example.com'])->assertStatus(400);

    expect($this->user->fresh()->scheduled_deletion_at)->toBeNull();
});

it('keeps the new email of a member who proves who they are through a provider', function (): void {
    $this->user->forceFill(['password' => null])->save();
    UserSocialAccount::factory()->create(['user_id' => $this->user->id, 'provider_name' => SocialiteProvider::GOOGLE->value, 'provider_id' => 'google-1']);

    $url = $this->postJson("{$this->account}/identity", ['change' => 'change_email', 'target' => 'ada.new@example.com', 'provider' => 'google'])->json('url');
    $this->from($this->page)->get($url)->assertRedirect();
    Socialite::fake('google', makeSocialiteUser('google-1', 'Ada', 'ada@example.com'));
    $this->get(route('auth.socialite.confirm.callback', ['provider' => 'google', 'code' => 'accepted']))->assertRedirect($this->page);

    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('identity.proven', ['change' => 'change_email', 'target' => 'ada.new@example.com'])
        ->where('identity.resumed', null));

    $this->post("{$this->account}/email", ['email' => 'ada.new@example.com'])->assertSessionHasNoErrors();
    Notification::assertSentOnDemand(VerifyEmailChange::class);
});

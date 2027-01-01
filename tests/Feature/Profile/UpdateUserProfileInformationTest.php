<?php

declare(strict_types=1);

use App\Actions\Fortify\UpdateUserProfileInformation;
use App\Actions\Profile\RequestEmailChange;
use App\Models\User;
use App\Notifications\Auth\NoticeOfEmailChangeRequest;
use App\Notifications\Auth\VerifyEmailChange;
use App\Support\Auth\AuthenticationSession;
use App\Support\Locales;
use App\Support\SameOriginUrl;
use App\Web\Account\Controllers\EmailChangeController;
use App\Web\Account\Controllers\ProfileController;
use App\Web\Account\ViewModels\ProfileViewModel;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\HttpKernel\Exception\HttpException;

mutates(UpdateUserProfileInformation::class, ProfileController::class, EmailChangeController::class, ProfileViewModel::class, RequestEmailChange::class);

beforeEach(function (): void {
    $this->action = new UpdateUserProfileInformation;
    $this->user = User::factory()->create([
        'name' => 'John Doe',
        'email' => 'john@example.com',
        'email_verified_at' => now(),
    ]);
});

describe('email change verification', function (): void {
    beforeEach(function (): void {
        Notification::fake();

        $this->verifiedUser = User::factory()->withWorkspace()->create([
            'email' => 'original@example.com',
            'email_verified_at' => now(),
        ]);
        $this->actingAs($this->verifiedUser);
        $this->page = route('app.settings.profile', $this->verifiedUser->currentWorkspace);
        $this->save = fn (User $user, array $changes): TestResponse => $this->from($this->page)->put(route('app.frame.account.profile.update', $user->currentWorkspace), [...$user->fresh()->only(['name', 'email', 'timezone', 'locale']), ...$changes]);
        $this->requestChange = function (User $user, string $email, array $proof = ['password' => 'password']): TestResponse {
            $this->postJson(route('app.frame.account.identity.store', $user->currentWorkspace), ['change' => 'change_email', 'target' => $email, ...$proof]);

            return $this->from($this->page)->post(route('app.frame.account.email.store', $user->currentWorkspace), ['email' => $email]);
        };
    });

    test('a new email is verified at the new address and announced to the old one', function (): void {
        ($this->requestChange)($this->verifiedUser, 'new@example.com')->assertRedirect($this->page);

        Notification::assertSentOnDemand(VerifyEmailChange::class, fn (VerifyEmailChange $notification, array $channels, AnonymousNotifiable $to): bool => $to->routes['mail'] === 'new@example.com');
        Notification::assertSentTo($this->verifiedUser, NoticeOfEmailChangeRequest::class);
        expect($this->verifiedUser->fresh())
            ->email->toBe('original@example.com')
            ->email_verified_at->not->toBeNull()
            ->and(AuthenticationSession::pendingOperation())->toBe([]);
    });

    test('saving the same email sends no verification', function (): void {
        ($this->save)($this->verifiedUser, ['name' => 'New Name'])->assertSessionHasNoErrors();

        expect($this->verifiedUser->fresh()->name)->toBe('New Name');
        Notification::assertNothingSent();
    });

    test('a member with two-factor gives a code before requesting an email change, and a recovery code is spent', function (): void {
        $user = User::factory()->withWorkspace()->withConfirmedMfa()->create();
        $this->actingAs($user);
        AuthenticationSession::markComplete($user);

        $this->postJson(route('app.frame.account.identity.store', $user->currentWorkspace), ['change' => 'change_email', 'target' => 'new@example.com', 'password' => 'password'])
            ->assertJsonValidationErrorFor('code');
        $this->postJson(route('app.frame.account.email.store', $user->currentWorkspace), ['email' => 'new@example.com'])->assertJsonValidationErrorFor('identity');
        Notification::assertNothingSent();

        ($this->requestChange)($user, 'new@example.com', ['password' => 'password', 'recovery_code' => 'recovery-code-one'])->assertSessionHasNoErrors();

        Notification::assertSentOnDemand(VerifyEmailChange::class);
        expect($user->fresh()->recoveryCodes())->not->toContain('recovery-code-one');
    });

    test('a passkey member requests the email change after the passkey ceremony', function (): void {
        $user = User::factory()->withWorkspace()->create(['password' => null]);
        $this->actingAs($user);
        createPasskey($user, 'MacBook Pro');

        $this->postJson(route('app.frame.account.identity.store', $user->currentWorkspace), ['change' => 'change_email', 'target' => 'new@example.com'])
            ->assertExactJson(['isProven' => false]);
        $this->postJson(route('app.frame.account.email.store', $user->currentWorkspace), ['email' => 'new@example.com'])->assertJsonValidationErrorFor('identity');
        Notification::assertNothingSent();

        AuthenticationSession::proveOperation($user, 'change_email', 'new@example.com');
        $this->post(route('app.frame.account.email.store', $user->currentWorkspace), ['email' => 'new@example.com'])->assertSessionHasNoErrors();

        Notification::assertSentOnDemand(VerifyEmailChange::class);
    });

    test('the verified email link applies the confirmed change only once', function (): void {
        ($this->requestChange)($this->verifiedUser, 'new@example.com');
        /** @var VerifyEmailChange $verification */
        $verification = Notification::sent(new AnonymousNotifiable, VerifyEmailChange::class)->sole();

        $this->get($verification->url)->assertRedirect();

        expect($this->verifiedUser->fresh()->email)->toBe('new@example.com')
            ->and($this->verifiedUser->fresh()->email_verified_at)->not->toBeNull();
        $this->get($verification->url)->assertForbidden();
    });

    test('the old address can block a confirmed email change', function (): void {
        ($this->requestChange)($this->verifiedUser, 'new@example.com');
        /** @var NoticeOfEmailChangeRequest $notice */
        $notice = Notification::sent($this->verifiedUser, NoticeOfEmailChangeRequest::class)->sole();
        /** @var VerifyEmailChange $verification */
        $verification = Notification::sent(new AnonymousNotifiable, VerifyEmailChange::class)->sole();

        $this->get($notice->blockVerificationUrl)->assertRedirect();
        $this->get($verification->url)->assertForbidden();

        expect($this->verifiedUser->fresh()->email)->toBe('original@example.com');
    });

    test('the timezone is saved while the email change waits', function (): void {
        ($this->save)($this->verifiedUser, ['email' => 'changed@example.com', 'timezone' => 'Europe/Lisbon'])->assertInertiaFlash('emailChange.email', 'changed@example.com');

        expect($this->verifiedUser->fresh())
            ->timezone->toBe('Europe/Lisbon')
            ->email->toBe('original@example.com');
    });

    test('a new language with a new email reloads the page once the change is requested', function (): void {
        ($this->save)($this->verifiedUser, ['email' => 'both-new@example.com', 'locale' => 'es'])
            ->assertInertiaFlash('emailChange.isNewLanguage', true);
        expect($this->verifiedUser->fresh()->only(['locale', 'email']))->toBe(['locale' => 'es', 'email' => 'original@example.com']);

        $this->postJson(route('app.frame.account.identity.store', $this->verifiedUser->currentWorkspace), ['change' => 'change_email', 'target' => 'both-new@example.com', 'password' => 'password']);
        $this->withHeaders(['X-Inertia' => 'true'])->from($this->page)->post(route('app.frame.account.email.store', $this->verifiedUser->currentWorkspace), ['email' => 'both-new@example.com'])
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', $this->page);
    });
});

describe('photo upload', function (): void {
    beforeEach(fn () => Storage::fake('public'));

    test('action does not error when profile_photo_path key is absent from input', function (): void {
        $this->action->update($this->user, [
            'name' => 'Renamed Without Photo Key',
            'email' => $this->user->email,
        ]);

        expect($this->user->fresh())
            ->name->toBe('Renamed Without Photo Key')
            ->profile_photo_path->toBeNull();
    });

    test('can upload valid photo', function ($format): void {
        $photo = UploadedFile::fake()->image("avatar.{$format}", 300, 300);

        // Store the file first (simulating what Filament does)
        $photoPath = $photo->storePublicly('profile-photos', ['disk' => 'public']);

        $this->action->update($this->user, [
            'name' => $this->user->name,
            'email' => $this->user->email,
            'profile_photo_path' => $photoPath,
        ]);

        $user = $this->user->fresh();
        expect($user->profile_photo_path)->toBe($photoPath)
            ->and(Storage::disk('public')->exists($user->profile_photo_path))->toBeTrue();
    })->with(['jpg', 'jpeg', 'png']);

    test('refuses a photo update that also swaps the email', function (): void {
        Notification::fake();
        $photo = UploadedFile::fake()->image('avatar.png', 400, 400);

        $photoPath = $photo->storePublicly('profile-photos', ['disk' => 'public']);

        expect(fn () => $this->action->update($this->user, [
            'name' => 'Photo User',
            'email' => 'photouser@example.com',
            'profile_photo_path' => $photoPath,
        ]))->toThrow(HttpException::class);

        expect($this->user->fresh())
            ->email->toBe('john@example.com')
            ->email_verified_at->not->toBeNull();

        Notification::assertNothingSent();
    });

    test('handles a photo update that keeps the email', function (): void {
        Notification::fake();
        $photo = UploadedFile::fake()->image('avatar.png', 400, 400);

        $photoPath = $photo->storePublicly('profile-photos', ['disk' => 'public']);

        $this->action->update($this->user, [
            'name' => 'Photo User',
            'email' => $this->user->email,
            'profile_photo_path' => $photoPath,
        ]);

        expect($this->user->fresh())
            ->name->toBe('Photo User')
            ->email->toBe('john@example.com')
            ->profile_photo_path->toBe($photoPath);
    });

    test('refuses a photo path another user owns, leaving their file in place', function (): void {
        Storage::fake('public');
        Storage::disk('public')->put('profile-photos/victim.png', onePixelPng());
        User::factory()->create(['profile_photo_path' => 'profile-photos/victim.png']);

        $this->actingAs($this->user)
            ->put('/user/profile-information', [
                'name' => 'John Doe',
                'email' => 'john@example.com',
                'profile_photo_path' => 'profile-photos/victim.png',
            ])
            ->assertSessionHasErrorsIn('updateProfileInformation', 'profile_photo_path');

        expect($this->user->fresh()->profile_photo_path)->toBeNull()
            ->and(Storage::disk('public')->exists('profile-photos/victim.png'))->toBeTrue();
    });

    test('refuses a photo path that is not an uploaded raster photo', function (string $path, string $contents): void {
        Storage::fake('public');
        Storage::disk('public')->put($path, $contents);

        expect(fn () => $this->action->update($this->user, [
            'name' => 'John Doe',
            'email' => 'john@example.com',
            'profile_photo_path' => $path,
        ]))->toThrow(ValidationException::class);

        expect($this->user->fresh()->profile_photo_path)->toBeNull()
            ->and(Storage::disk('public')->exists($path))->toBeTrue();
    })->with([
        'a company logo' => ['12/logo.png', onePixelPng()],
        'a traversal out of the photo directory' => ['profile-photos/../12/logo.png', onePixelPng()],
        'an svg in the photo directory' => ['profile-photos/avatar.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'],
    ]);

    test('null profile_photo_path does not delete existing photo', function (): void {
        Storage::fake('public');

        $photo = UploadedFile::fake()->image('avatar.png', 300, 300);
        $photoPath = $photo->storePublicly('profile-photos', ['disk' => 'public']);

        $this->action->update($this->user, [
            'name' => $this->user->name,
            'email' => $this->user->email,
            'profile_photo_path' => $photoPath,
        ]);

        expect($this->user->fresh()->profile_photo_path)->toBe($photoPath);

        $this->action->update($this->user, [
            'name' => $this->user->name,
            'email' => $this->user->email,
            'profile_photo_path' => null,
        ]);

        expect($this->user->fresh()->profile_photo_path)->toBe($photoPath)
            ->and(Storage::disk('public')->exists($photoPath))->toBeTrue();
    });

    test('empty string profile_photo_path does not delete existing photo', function (): void {
        Storage::fake('public');

        $photo = UploadedFile::fake()->image('avatar.png', 300, 300);
        $photoPath = $photo->storePublicly('profile-photos', ['disk' => 'public']);

        $this->action->update($this->user, [
            'name' => $this->user->name,
            'email' => $this->user->email,
            'profile_photo_path' => $photoPath,
        ]);

        $this->action->update($this->user, [
            'name' => $this->user->name,
            'email' => $this->user->email,
            'profile_photo_path' => '',
        ]);

        expect($this->user->fresh()->profile_photo_path)->toBe($photoPath)
            ->and(Storage::disk('public')->exists($photoPath))->toBeTrue();
    });
});

describe('photo url generation', function (): void {
    beforeEach(function (): void {
        Storage::fake('public');

        Route::get('/_test/avatar-url', function () {
            return auth()->user()->getFilamentAvatarUrl();
        })->middleware(['web', 'auth']);
    });

    test('avatar url uses current request host instead of APP_URL', function (): void {
        config(['app.url' => 'https://relaticle.test']);

        $user = User::factory()->create([
            'profile_photo_path' => 'profile-photos/test.png',
        ]);

        $response = $this->actingAs($user)
            ->get('https://app.relaticle.test/_test/avatar-url');

        $response->assertOk();
        expect($response->getContent())->toBe('https://app.relaticle.test/storage/profile-photos/test.png');
    });

    test('avatar url falls back to absolute disk url when request host is localhost', function (): void {
        config(['app.url' => 'https://relaticle.test']);
        Storage::fake('public', ['url' => 'https://relaticle.test/storage']);

        $user = User::factory()->make([
            'profile_photo_path' => 'profile-photos/test.png',
        ]);

        // Queue workers / scheduler hydrate Request from empty CLI globals, which
        // yields a `localhost` host, so the helper must fall back to the disk URL.
        app()->instance('request', Request::create('http://localhost/'));

        expect($user->getFilamentAvatarUrl())
            ->toStartWith('https://relaticle.test/storage/profile-photos/');
    });

    test('SameOriginUrl rewrites disk url to current request host', function (): void {
        config(['app.url' => 'https://relaticle.test']);

        Route::get('/_test/rewrite-url', fn (): string => SameOriginUrl::rewrite('https://relaticle.test/storage/profile-photos/x.png'))
            ->middleware(['web', 'auth']);

        $response = $this->actingAs(User::factory()->create())
            ->get('https://app.relaticle.test/_test/rewrite-url');

        $response->assertOk();
        expect($response->getContent())->toBe('https://app.relaticle.test/storage/profile-photos/x.png');
    });

    test('SameOriginUrl leaves external host URLs untouched', function (): void {
        config(['app.url' => 'https://relaticle.test']);

        Route::get('/_test/external-url', fn (): string => SameOriginUrl::rewrite('https://my-bucket.s3.amazonaws.com/profile-photos/x.png?X-Amz-Signature=abc'))
            ->middleware(['web', 'auth']);

        $response = $this->actingAs(User::factory()->create())
            ->get('https://app.relaticle.test/_test/external-url');

        $response->assertOk();
        expect($response->getContent())->toBe('https://my-bucket.s3.amazonaws.com/profile-photos/x.png?X-Amz-Signature=abc');
    });

    test('avatar url preserves query string from disk url', function (): void {
        config(['app.url' => 'https://relaticle.test']);

        $user = User::factory()->create([
            'profile_photo_path' => 'profile-photos/test.png',
        ]);

        Route::get('/_test/avatar-url-query', function () {
            // Force a disk URL that includes a query string (e.g. signed URL style).
            $disk = Mockery::mock(FilesystemAdapter::class);
            $disk->shouldReceive('url')
                ->andReturnUsing(fn (string $path): string => 'https://relaticle.test/storage/'.$path.'?signature=abc123');
            $disk->shouldIgnoreMissing();

            Storage::shouldReceive('disk')->andReturn($disk);

            return auth()->user()->getFilamentAvatarUrl();
        })->middleware(['web', 'auth']);

        $response = $this->actingAs($user)
            ->get('https://app.relaticle.test/_test/avatar-url-query');

        $response->assertOk();
        expect($response->getContent())
            ->toBe('https://app.relaticle.test/storage/profile-photos/test.png?signature=abc123');
    });
});

describe('timezone', function (): void {
    test('rejects an identifier that is not a real timezone', function (): void {
        $user = User::factory()->withWorkspace()->create(['timezone' => 'Asia/Tokyo']);

        expect(fn () => $this->action->update($user, [
            'name' => $user->name,
            'email' => $user->email,
            'timezone' => 'Mars/Olympus_Mons',
        ]))->toThrow(ValidationException::class);

        expect($user->fresh()->timezone)->toBe('Asia/Tokyo');
    });

    test('action leaves the timezone untouched when the key is absent from input', function (): void {
        $user = User::factory()->withWorkspace()->create(['timezone' => 'Asia/Tokyo']);

        $this->action->update($user, [
            'name' => 'Renamed Without Timezone Key',
            'email' => $user->email,
        ]);

        expect($user->fresh())
            ->name->toBe('Renamed Without Timezone Key')
            ->timezone->toBe('Asia/Tokyo');
    });
});

describe('the raw profile-information route', function (): void {
    test('a direct request cannot change the account email without an identity proof', function (): void {
        $user = User::factory()->withWorkspace()->create([
            'email' => 'owner@example.com',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($user)
            ->putJson(route('user-profile-information.update'), [
                'name' => $user->name,
                'email' => 'attacker@example.com',
            ])
            ->assertStatus(423);

        expect($user->fresh())
            ->email->toBe('owner@example.com')
            ->email_verified_at->not->toBeNull();
    });

    test('a direct request cannot put a web link in the name', function (): void {
        $this->actingAs($this->user)
            ->putJson(route('user-profile-information.update'), [
                'name' => 'Claim your bonus https://example.com',
                'email' => $this->user->email,
            ])
            ->assertJsonValidationErrorFor('name');

        expect($this->user->fresh()->name)->toBe('John Doe');
    });

    test('a direct request may still update non-credential fields', function (): void {
        $user = User::factory()->withWorkspace()->create([
            'name' => 'Original Name',
            'email' => 'owner@example.com',
        ]);

        $this->actingAs($user)
            ->putJson(route('user-profile-information.update'), [
                'name' => 'Renamed Over Http',
                'email' => 'owner@example.com',
            ])
            ->assertSuccessful();

        expect($user->fresh())
            ->name->toBe('Renamed Over Http')
            ->email->toBe('owner@example.com');
    });
});

describe('language', function (): void {
    afterEach(fn () => Locales::apply(config('app.default_locale')));

    test('rejects a language outside the list', function (): void {
        $user = User::factory()->withWorkspace()->create(['locale' => 'de']);

        expect(fn () => $this->action->update($user, [
            'name' => $user->name,
            'email' => $user->email,
            'locale' => 'xx',
        ]))->toThrow(ValidationException::class);

        expect($user->fresh()->locale)->toBe('de');
    });

    test('action leaves the language untouched when the key is absent from input', function (): void {
        $user = User::factory()->withWorkspace()->create(['locale' => 'es']);

        $this->action->update($user, ['name' => 'Renamed', 'email' => $user->email]);

        expect($user->fresh()->locale)->toBe('es');
    });

    test('saves and clears the language, and keeps the page while it stays the same', function (): void {
        $user = User::factory()->withPersonalWorkspace()->create(['email' => 'lang@example.com', 'locale' => null]);
        $this->actingAs($user);
        $page = route('app.settings.profile', $user->currentWorkspace);
        $save = fn (?string $locale): TestResponse => $this->from($page)->put(route('app.frame.account.profile.update', $user->currentWorkspace), ['name' => $user->name, 'email' => 'lang@example.com', 'locale' => $locale], ['X-Inertia' => 'true']);

        $save('de')->assertStatus(409);
        expect($user->fresh()->locale)->toBe('de');
        Locales::apply('de');

        $save('de')->assertRedirect($page);
        $this->get($page)->assertInertia(fn (AssertableInertia $inertia): AssertableInertia => $inertia->where('profile.locale', 'de'));

        $save(null)->assertStatus(409);
        expect($user->fresh()->locale)->toBeNull();
    });

    test('sends the saved notice in the new language', function (): void {
        app('translator')->addLines(['*.Saved' => 'Gespeichert'], 'de');
        $user = User::factory()->withPersonalWorkspace()->create(['email' => 'notice@example.com', 'locale' => 'en']);
        $this->actingAs($user);

        $this->withHeaders(['X-Inertia' => 'true'])->put(route('app.frame.account.profile.update', $user->currentWorkspace), ['name' => $user->name, 'email' => 'notice@example.com', 'locale' => 'de'])
            ->assertStatus(409);

        FilamentNotification::assertNotified('Gespeichert');
    });

    test('a stored language that is no longer listed does not block saving', function (): void {
        $user = User::factory()->withWorkspace()->create(['email' => 'stale@example.com', 'locale' => 'xx']);
        $this->actingAs($user);
        $page = route('app.settings.profile', $user->currentWorkspace);

        $this->get($page)->assertInertia(fn (AssertableInertia $inertia): AssertableInertia => $inertia->where('profile.locale', null));
        $this->from($page)->put(route('app.frame.account.profile.update', $user->currentWorkspace), ['name' => 'Renamed', 'email' => 'stale@example.com', 'locale' => null])
            ->assertSessionHasNoErrors();

        expect($user->fresh()->name)->toBe('Renamed');
    });
});

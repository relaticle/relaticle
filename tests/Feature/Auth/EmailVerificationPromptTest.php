<?php

declare(strict_types=1);

use App\Domain\Auth\Actions\ResendVerificationEmail;
use App\Models\User;
use App\Notifications\Auth\VerifyEmail;
use App\Providers\FortifyServiceProvider;
use App\Web\Auth\Controllers\EmailVerificationController;
use App\Web\Auth\ViewModels\EmailVerificationViewModel;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia;

mutates(FortifyServiceProvider::class);
mutates(EmailVerificationController::class, ResendVerificationEmail::class, EmailVerificationViewModel::class);

function verificationLinkFor(User $user): string
{
    return URL::temporarySignedRoute('app.verification.verify', now()->addMinutes(60), ['id' => $user->getKey(), 'hash' => sha1($user->getEmailForVerification())]);
}

test('unverified user hitting the Fortify verification-notice route is sent to the verification page', function (): void {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)
        ->get('/email/verify')
        ->assertRedirect(route('app.verification'));
});

test('a verified user on the Fortify verification routes lands in the app', function (string $method, string $path): void {
    $user = User::factory()->create();

    $landing = $this->actingAs($user)->call($method, $path)->assertRedirect()->headers->get('Location');

    $this->get($landing)->assertRedirect(url()->getAppUrl());
})->with([
    'the notice' => ['GET', '/email/verify'],
    'a new link' => ['POST', '/email/verification-notification'],
]);

test('the prompt names the address the verification link was sent to', function (): void {
    $user = User::factory()->unverified()->create(['email' => 'pending@example.test']);

    $this->actingAs($user)->get(route('app.verification'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('Auth/VerifyEmail')
        ->where('email', 'pending@example.test')
        ->where('urls.send', route('app.verification.store')));
});

test('the prompt resends the verification email once, and the wait outlives the page', function (): void {
    Notification::fake();
    $user = User::factory()->unverified()->create();
    $this->actingAs($user);

    $this->postJson(route('app.verification.store'))->assertOk()->assertJsonPath('notice.status', 'success');
    $this->postJson(route('app.verification.store'))->assertOk()->assertJsonPath('notice.status', 'danger');

    Notification::assertSentToTimes($user, VerifyEmail::class, 1);
    expect($this->get(route('app.verification'))->inertiaProps('wait'))->toBeGreaterThan(0);
});

test('the Fortify resend route shares the prompt cooldown', function (): void {
    Notification::fake();
    $user = User::factory()->unverified()->create();
    $this->actingAs($user);

    $this->postJson(route('app.verification.store'))->assertOk();
    $this->post(route('verification.send'));
    $this->post(route('verification.send'));

    Notification::assertSentToTimes($user, VerifyEmail::class, 1);
});

test('signing up starts the resend cooldown', function (): void {
    Notification::fake();
    $email = 'cooldown-'.uniqid().'@gmail.com';
    $this->postJson(route('app.login.method'), ['email' => $email]);
    $this->postJson(route('app.register.store'), ['email' => $email, 'password' => 'Password123!'])->assertJsonPath('refusal', null);
    $user = User::query()->where('email', $email)->sole();

    $this->actingAs($user)->postJson(route('app.verification.store'))->assertJsonPath('notice.status', 'danger');

    Notification::assertSentToTimes($user, VerifyEmail::class, 1);
});

test('resending after the address was verified elsewhere moves the user on instead of claiming a resend', function (): void {
    Notification::fake();
    $user = User::factory()->unverified()->create();
    $this->actingAs($user);
    $user->markEmailAsVerified();

    $this->postJson(route('app.verification.store'))->assertOk()->assertExactJson(['url' => route('app.entrance')]);

    Notification::assertNothingSent();
});

test('changing the address again inside the cooldown still mails the new address', function (): void {
    Notification::fake();

    $user = User::factory()->unverified()->create(['email' => 'first@example.test']);

    $user->sendEmailVerificationNotification();

    $user->forceFill(['email' => 'second@example.test'])->save();

    $user->sendEmailVerificationNotification();

    Notification::assertSentToTimes($user, VerifyEmail::class, 2);
});

test('the prompt lets a signed-in user sign out to use another address', function (): void {
    $user = User::factory()->unverified()->create();
    $this->actingAs($user);

    expect($this->get(route('app.verification'))->inertiaProps('urls.signOut'))->toBe(route('app.logout'));
    $this->post(route('app.logout'))->assertRedirect(route('app.login'));

    $this->assertGuest();
});

test('the emailed verification link persists verification for the signed-in recipient', function (): void {
    $user = User::factory()->unverified()->create();
    $notification = new VerifyEmail;
    $notification->url = verificationLinkFor($user);
    $html = (string) $notification->toMail($user)->render();
    $document = new DOMDocument;
    @$document->loadHTML($html);
    $link = (new DOMXPath($document))->query('//a[contains(@href, "email-verification/verify")]')->item(0);

    expect($link)->toBeInstanceOf(DOMElement::class);

    $this->actingAs($user)->get($link->getAttribute('href'))->assertRedirect();

    expect($user->refresh()->email_verified_at)->not->toBeNull();
});

test('opening a verification link without a session requires login and resumes verification afterward', function (): void {
    $user = User::factory()->unverified()->create();
    $url = verificationLinkFor($user);

    $this->get($url)
        ->assertRedirect(route('app.login'))
        ->assertSessionHas('url.intended', $url);

    expect($user->refresh()->email_verified_at)->toBeNull();

    $this->postJson(route('app.login.method'), ['email' => $user->email]);
    $this->postJson(route('app.login.store'), ['email' => $user->email, 'password' => 'password'])->assertJsonPath('url', $url);

    $this->get($url)->assertRedirect();

    expect($user->refresh()->email_verified_at)->not->toBeNull();
});

test('an expired verification link leaves the recipient unverified', function (): void {
    $this->freezeTime();
    $user = User::factory()->unverified()->create();
    $url = verificationLinkFor($user);
    $this->travel(61)->minutes();

    $this->actingAs($user)->get($url)
        ->assertRedirect(route('app.verification'));

    FilamentNotification::assertNotified(__('auth.verify_email.link_unusable'));

    expect($user->refresh()->email_verified_at)->toBeNull();
});

test('a verification link cannot verify a different signed-in user', function (): void {
    $recipient = User::factory()->unverified()->create();
    $otherUser = User::factory()->unverified()->create();

    $this->actingAs($otherUser)->get(verificationLinkFor($recipient))
        ->assertRedirect(route('app.verification'));

    expect($recipient->refresh()->email_verified_at)->toBeNull()
        ->and($otherUser->refresh()->email_verified_at)->toBeNull();
});

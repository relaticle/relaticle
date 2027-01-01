<?php

declare(strict_types=1);

use App\Models\User;
use App\Notifications\Auth\NoticeOfEmailChangeRequest;
use App\Notifications\Auth\ResetPassword;
use App\Notifications\Auth\VerifyEmail;
use App\Notifications\Auth\VerifyEmailChange;
use Filament\Auth\Notifications\NoticeOfEmailChangeRequest as FilamentNoticeOfEmailChangeRequest;
use Filament\Auth\Notifications\ResetPassword as FilamentResetPassword;
use Filament\Auth\Notifications\VerifyEmail as FilamentVerifyEmail;
use Filament\Auth\Notifications\VerifyEmailChange as FilamentVerifyEmailChange;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;

mutates(VerifyEmail::class);
mutates(VerifyEmailChange::class);
mutates(ResetPassword::class);
mutates(NoticeOfEmailChangeRequest::class);

it('resolves the branded subclasses from the filament class names', function (): void {
    expect(resolve(FilamentVerifyEmail::class))->toBeInstanceOf(VerifyEmail::class)
        ->and(resolve(FilamentVerifyEmailChange::class))->toBeInstanceOf(VerifyEmailChange::class)
        ->and(resolve(FilamentResetPassword::class, ['token' => 'abc']))->toBeInstanceOf(ResetPassword::class)
        ->and(resolve(FilamentNoticeOfEmailChangeRequest::class, ['newEmail' => 'new@example.com', 'blockVerificationUrl' => 'https://relaticle.test/block']))
        ->toBeInstanceOf(NoticeOfEmailChangeRequest::class);
});

it('renders the verify email mail with the branded copy', function (): void {
    $user = User::factory()->unverified()->create();
    $notification = new VerifyEmail;
    $notification->url = 'https://app.relaticle.test/verify/123';

    $message = $notification->toMail($user);

    expect($message->subject)->toBe(__('mail.verify_email.subject'))
        ->and((string) $message->render())->toContain(__('mail.verify_email.heading'))
        ->and((string) $message->render())->toContain('https://app.relaticle.test/verify/123')
        ->and((string) $message->render())->toContain(__('mail.footer.reason.account', ['company' => config('relaticle.company.name')]));
});

it('renders the verify email mail naming the link expiry', function (): void {
    config(['auth.verification.expire' => 45]);
    $notification = new VerifyEmail;
    $notification->url = 'https://app.relaticle.test/verify/123';

    expect((string) $notification->toMail(User::factory()->unverified()->create())->render())
        ->toContain(__('mail.verify_email.body', ['count' => 45]));
});

it('sends the verify mail naming the link expiry in both the html and the plain-text part', function (): void {
    config(['auth.verification.expire' => 45]);

    User::factory()->unverified()->create()->sendEmailVerificationNotification();

    $sent = Mail::mailer('array')->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
    $expiry = __('mail.verify_email.body', ['count' => 45]);

    expect($sent->getTextBody())->toContain($expiry)
        ->and($sent->getHtmlBody())->toContain($expiry);
});

it('renders the verify email change mail naming the new address and the link expiry', function (): void {
    config(['auth.verification.expire' => 45]);
    $notification = new VerifyEmailChange;
    $notification->url = 'https://app.relaticle.test/verify-change/123';

    $message = $notification->toMail(Notification::route('mail', 'new@example.com'));
    $html = (string) $message->render();

    expect($message->subject)->toBe(__('mail.verify_email_change.subject'))
        ->and($html)->toContain(__('mail.verify_email_change.heading', ['email' => 'new@example.com']))
        ->and($html)->toContain('This link expires in 45 minutes.')
        ->and($html)->not->toContain('mail.verify_email_change.');
});

it('renders the email change notice naming the new address', function (): void {
    $user = User::factory()->create();

    $message = (new NoticeOfEmailChangeRequest('new@example.com', 'https://relaticle.test/block'))->toMail($user);

    expect($message->subject)->toBe(__('mail.email_change_notice.subject'))
        ->and((string) $message->render())->toContain(__('mail.email_change_notice.heading', ['email' => 'new@example.com']))
        ->and((string) $message->render())->toContain('href="https://relaticle.test/block"');
});

it('renders the reset password mail with the expiry', function (): void {
    config(['auth.passwords.users.expire' => 45]);
    $user = User::factory()->create();
    $notification = new ResetPassword('token');
    $notification->url = 'https://app.relaticle.test/reset/token';

    $message = $notification->toMail($user);

    expect($message->subject)->toBe(__('mail.reset_password.subject'))
        ->and((string) $message->render())->toContain(__('mail.reset_password.body', ['count' => 45]));
});

it('sends the branded verify mail through the model method with the signed verification url', function (): void {
    Notification::fake();
    $this->freezeTime();

    $user = User::factory()->unverified()->create();

    $user->sendEmailVerificationNotification();

    Notification::assertSentTo(
        $user,
        VerifyEmail::class,
        fn (VerifyEmail $notification): bool => $notification->url === URL::temporarySignedRoute('app.verification.verify', now()->addMinutes(config('auth.verification.expire', 60)), ['id' => $user->getKey(), 'hash' => sha1($user->email)]),
    );
});

it('sends the branded reset mail through the model method with the signed reset url', function (): void {
    Notification::fake();

    $user = User::factory()->create();

    $user->sendPasswordResetNotification('token');

    Notification::assertSentTo(
        $user,
        ResetPassword::class,
        fn (ResetPassword $notification): bool => $notification->url === URL::signedRoute('app.password.reset', ['email' => $user->email, 'token' => 'token']),
    );
});

it('queues the sign-in and recovery links encrypted', function (): void {
    Queue::fake();
    $user = User::factory()->unverified()->create();

    $user->sendEmailVerificationNotification();
    $user->sendPasswordResetNotification('token');
    Notification::route('mail', 'new@example.com')->notify(new VerifyEmailChange);
    $user->notify(new NoticeOfEmailChangeRequest('new@example.com', 'https://relaticle.test/block'));

    Queue::assertPushed(SendQueuedNotifications::class, 4);
    Queue::assertNotPushed(SendQueuedNotifications::class, fn (SendQueuedNotifications $job): bool => ! $job->shouldBeEncrypted);
});

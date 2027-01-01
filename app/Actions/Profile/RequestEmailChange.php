<?php

declare(strict_types=1);

namespace App\Actions\Profile;

use App\Models\User;
use App\Support\Auth\AuthenticationSession;
use App\Support\Auth\EmailProbeLimiter;
use App\Support\EmailAddress;
use Filament\Auth\Notifications\NoticeOfEmailChangeRequest;
use Filament\Auth\Notifications\VerifyEmailChange;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use League\Uri\Components\Query;

final readonly class RequestEmailChange
{
    public function execute(User $user, string $newEmail): void
    {
        resolve(EmailProbeLimiter::class)->hit($user);

        $newEmail = EmailAddress::canonicalize($newEmail);

        Validator::make(['email' => $newEmail], [
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user->getKey())],
        ])->validate();

        $user = DB::transaction(function () use ($user, $newEmail): User {
            $lockedUser = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            AuthenticationSession::consumeOperation($lockedUser, 'change_email', $newEmail);

            return $lockedUser;
        });

        $expiresAt = now()->addMinutes(config('auth.verification.expire', 60));
        $change = ['id' => $user->getKey(), 'email' => encrypt($newEmail)];

        $notification = resolve(VerifyEmailChange::class);
        $notification->url = URL::temporarySignedRoute('app.email-change.verify', $expiresAt, $change);
        $verificationSignature = Query::new($notification->url)->get('signature');

        cache()->put($verificationSignature, true, ttl: now()->addHour());

        $user->notify(resolve(NoticeOfEmailChangeRequest::class, [
            'blockVerificationUrl' => URL::temporarySignedRoute('app.email-change.block', $expiresAt, [...$change, 'verificationSignature' => $verificationSignature]),
            'newEmail' => $newEmail,
        ]));

        Notification::route('mail', $newEmail)->notify($notification);
    }
}

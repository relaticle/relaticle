<?php

declare(strict_types=1);

namespace App\Domain\Auth\Actions;

use App\Domain\Auth\Enums\AccountAttempt;
use App\Domain\Auth\Support\AttemptPace;
use App\Support\EmailAddress;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Timebox;

/**
 * Answers nothing: an unknown address and a second request for a known one look like a sent mail,
 * so nobody can ask here which accounts exist.
 */
final readonly class SendPasswordResetLink
{
    public function __construct(private AttemptPace $pace, private Timebox $timebox) {}

    public function execute(string $email, string $ip): void
    {
        $this->pace->count(AccountAttempt::ResetLink, $ip);

        $this->timebox->call(function () use ($email): void {
            try {
                Password::broker('users')->sendResetLink(['email' => EmailAddress::canonicalize($email)]);
            } catch (UniqueConstraintViolationException) {
                // Another request for this address made its token a moment earlier, and sends the mail.
            }
        }, (int) config('auth.timebox_duration', 200_000));
    }
}

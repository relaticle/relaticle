<?php

declare(strict_types=1);

namespace App\Domain\Auth\Enums;

/**
 * What a visitor may try only a few times a minute.
 */
enum AccountAttempt: string
{
    case Password = 'password';
    case Signup = 'signup';
    case ResetLink = 'reset-link';
    case PasswordReset = 'password-reset';
    case VerificationEmail = 'verification-email';

    public function perMinute(): int
    {
        return match ($this) {
            self::Password, self::Signup => 5,
            self::ResetLink, self::PasswordReset, self::VerificationEmail => 2,
        };
    }
}

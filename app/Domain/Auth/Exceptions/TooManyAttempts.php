<?php

declare(strict_types=1);

namespace App\Domain\Auth\Exceptions;

use Illuminate\Validation\ValidationException;

final class TooManyAttempts extends ValidationException
{
    public int $seconds = 0;

    public static function waitFor(int $seconds): self
    {
        $exception = self::withMessages(['throttled' => __('auth.login.signup_throttled_body', ['seconds' => $seconds])]);
        $exception->seconds = $seconds;

        return $exception;
    }
}

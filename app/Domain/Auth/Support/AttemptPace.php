<?php

declare(strict_types=1);

namespace App\Domain\Auth\Support;

use App\Domain\Auth\Enums\AccountAttempt;
use App\Domain\Auth\Exceptions\TooManyAttempts;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Counts the tries of one visitor or one account, whichever page they come from.
 */
final readonly class AttemptPace
{
    public function count(AccountAttempt $attempt, string $by): void
    {
        $key = "account-attempt:{$attempt->value}:".hash('sha256', $by);

        if (RateLimiter::tooManyAttempts($key, $attempt->perMinute())) {
            throw TooManyAttempts::waitFor(RateLimiter::availableIn($key));
        }

        RateLimiter::hit($key);
    }
}

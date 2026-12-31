<?php

declare(strict_types=1);

namespace App\Domain\Auth\Actions;

use App\Domain\Auth\Enums\AccountAttempt;
use App\Domain\Auth\Exceptions\TooManyAttempts;
use App\Domain\Auth\Support\AttemptPace;
use App\Models\User;

final readonly class ResendVerificationEmail
{
    public function __construct(private AttemptPace $pace) {}

    /**
     * @return bool false when the address is verified already, so there is nothing to send
     */
    public function execute(User $user, string $ip): bool
    {
        $this->pace->count(AccountAttempt::VerificationEmail, $ip);
        $this->pace->count(AccountAttempt::VerificationEmail, (string) $user->getKey());

        if ($user->hasVerifiedEmail()) {
            return false;
        }

        $cooldown = $user->verificationEmailCooldown();

        if ($cooldown > 0) {
            throw TooManyAttempts::waitFor($cooldown);
        }

        $user->sendEmailVerificationNotification();

        return true;
    }
}

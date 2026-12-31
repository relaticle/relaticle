<?php

declare(strict_types=1);

namespace App\Domain\Auth\Actions;

use App\Domain\Auth\Enums\AccountAttempt;
use App\Domain\Auth\Enums\SignupRefusal;
use App\Domain\Auth\Exceptions\SignupRefused;
use App\Domain\Auth\Support\AttemptPace;
use App\Models\User;

/**
 * Runs before the form is validated: validation looks up the mail domain and spends the challenge token.
 */
final readonly class StartSignup
{
    public function __construct(private AttemptPace $pace, private CheckSignupOpen $signupOpen) {}

    public function execute(string $email, string $ip): void
    {
        $this->pace->count(AccountAttempt::Signup, $ip);
        $this->signupOpen->execute($ip);

        if (User::query()->where('email', $email)->exists()) {
            throw SignupRefused::because(SignupRefusal::ExistingAccount, __('auth.login.account_exists'));
        }
    }
}

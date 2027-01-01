<?php

declare(strict_types=1);

namespace App\Domain\Auth\Actions;

use App\Actions\Auth\AuthenticatePassword;
use App\Domain\Auth\Enums\AccountAttempt;
use App\Domain\Auth\Support\AttemptPace;
use SensitiveParameter;

final readonly class SignInWithPassword
{
    public function __construct(private AttemptPace $pace, private AuthenticatePassword $authenticate) {}

    /**
     * @return string where the visitor goes next, which is the second factor when the account has one
     */
    public function execute(string $email, #[SensitiveParameter] string $password, string $ip): string
    {
        $this->pace->count(AccountAttempt::Password, $ip);

        return $this->authenticate->execute($email, $password);
    }
}

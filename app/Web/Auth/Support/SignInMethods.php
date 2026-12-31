<?php

declare(strict_types=1);

namespace App\Web\Auth\Support;

use App\Domain\Auth\Actions\CheckSignupOpen;
use App\Domain\Auth\Actions\DiscoverSignInMethod;
use App\Domain\Auth\Enums\SignInStep;
use App\Domain\Auth\Exceptions\SignupRefused;
use App\Support\Auth\AuthenticationSession;
use App\Web\Auth\ViewModels\SignInAnswerViewModel;

/**
 * Asks how an address signs in, and keeps the answered address in the session. A password or a sign-up counts only for that
 * address, so trying many addresses costs a lookup each and meets the daily limit of `DiscoverSignInMethod`.
 */
final readonly class SignInMethods
{
    public function __construct(private DiscoverSignInMethod $discover, private CheckSignupOpen $signupOpen) {}

    public function hasAnsweredFor(string $email): bool
    {
        return AuthenticationSession::signInEmail() === $email;
    }

    public function answer(string $email, string $ip, ?SignupRefused $refused = null): SignInAnswerViewModel
    {
        $method = $this->discover->execute($email, $ip);
        AuthenticationSession::rememberSignInEmail($email);

        if ($refused instanceof SignupRefused) {
            return SignInAnswerViewModel::refuse($refused, $method);
        }

        if ($method->step === SignInStep::Signup) {
            try {
                $this->signupOpen->execute($ip);
            } catch (SignupRefused $refused) {
                return SignInAnswerViewModel::refuse($refused);
            }
        }

        return SignInAnswerViewModel::ask($method);
    }
}

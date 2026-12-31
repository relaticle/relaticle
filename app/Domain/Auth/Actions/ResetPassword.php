<?php

declare(strict_types=1);

namespace App\Domain\Auth\Actions;

use App\Domain\Auth\Enums\AccountAttempt;
use App\Domain\Auth\Support\AttemptPace;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use SensitiveParameter;

final readonly class ResetPassword
{
    public function __construct(private AttemptPace $pace) {}

    /**
     * @return string the status of the password broker, such as `Password::PASSWORD_RESET`
     */
    public function execute(string $email, #[SensitiveParameter] string $token, #[SensitiveParameter] string $password, string $ip): string
    {
        $this->pace->count(AccountAttempt::PasswordReset, $ip);

        if ($email !== '') {
            $this->pace->count(AccountAttempt::PasswordReset, $email);
        }

        return (string) Password::broker('users')->reset(
            ['email' => $email, 'token' => $token, 'password' => $password],
            function (User $user) use ($password): void {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($user));
            },
        );
    }
}

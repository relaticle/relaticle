<?php

declare(strict_types=1);

namespace App\Domain\Auth\Actions;

use App\Domain\Auth\Data\SignInMethod;
use App\Domain\Auth\Enums\SignInStep;
use App\Enums\SocialiteProvider;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Timebox;
use Illuminate\Validation\ValidationException;

final readonly class DiscoverSignInMethod
{
    private const int PER_MINUTE = 20;

    private const int PER_DAY = 300;

    private const int PER_ADDRESS = 5;

    public function __construct(private Timebox $timebox) {}

    public function execute(string $email, string $ip): SignInMethod
    {
        $this->count($email, $ip);

        /**
         * The Timebox pads every branch to the same duration so the response
         * body stays the only existence oracle, not the response time.
         */
        return $this->timebox->call(fn (): SignInMethod => $this->methodOf($email), (int) config('auth.timebox_duration', 200_000));
    }

    private function methodOf(string $email): SignInMethod
    {
        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            return new SignInMethod(SignInStep::Signup);
        }

        if ($user->hasPasskey()) {
            return new SignInMethod(SignInStep::Passkey, hasPassword: $user->hasPassword());
        }

        if ($user->hasPassword()) {
            return new SignInMethod(SignInStep::Password);
        }

        $provider = SocialiteProvider::tryFrom((string) $user->availableSocialAccount()?->provider_name);

        return new SignInMethod($provider === null ? SignInStep::Password : SignInStep::Social, provider: $provider);
    }

    private function count(string $email, string $ip): void
    {
        $minuteKey = 'login-discover-ip:'.$ip;

        if (RateLimiter::tooManyAttempts($minuteKey, self::PER_MINUTE)) {
            throw $this->tooMany(__('auth.throttle', ['seconds' => RateLimiter::availableIn($minuteKey)]));
        }

        /**
         * The daily cap makes list enumeration expensive; a global per-email
         * limiter is omitted on purpose, it would let anyone lock a victim out.
         */
        $dayKey = 'login-discover-ip-day:'.$ip;

        if (RateLimiter::tooManyAttempts($dayKey, self::PER_DAY)) {
            throw $this->tooMany(__('auth.throttle_long'));
        }

        $emailKey = 'login-discover:'.$email.'|'.$ip;

        if (RateLimiter::tooManyAttempts($emailKey, self::PER_ADDRESS)) {
            throw $this->tooMany(__('auth.throttle', ['seconds' => RateLimiter::availableIn($emailKey)]));
        }

        RateLimiter::hit($minuteKey, 60);
        RateLimiter::hit($dayKey, 86400);
        RateLimiter::hit($emailKey, 60);
    }

    private function tooMany(string $message): ValidationException
    {
        return ValidationException::withMessages(['email' => $message]);
    }
}

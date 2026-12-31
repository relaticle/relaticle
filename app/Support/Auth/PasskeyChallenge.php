<?php

declare(strict_types=1);

namespace App\Support\Auth;

use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Laravel\Passkeys\Support\WebAuthn;
use Webauthn\PublicKeyCredentialRequestOptions;

final readonly class PasskeyChallenge
{
    public static function remember(PublicKeyCredentialRequestOptions $options): void
    {
        Cache::put(self::key(), WebAuthn::toJson($options), now()->addMinutes((int) config('session.lifetime')));
    }

    /**
     * @throws ValidationException
     */
    public static function pull(): PublicKeyCredentialRequestOptions
    {
        $serialized = Cache::pull(self::key());

        if (! is_string($serialized)) {
            throw ValidationException::withMessages([
                'credential' => __('Passkey verification session expired. Please try again.'),
            ]);
        }

        return WebAuthn::fromJson($serialized, PublicKeyCredentialRequestOptions::class);
    }

    // Never kept in the session itself: an overlapping request saves its older copy over it.
    private static function key(): string
    {
        return 'passkey.challenge:'.hash('sha256', session()->token());
    }
}

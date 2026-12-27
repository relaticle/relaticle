<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth\Concerns;

use App\Enums\SocialiteProvider;
use GuzzleHttp\Exception\ClientException;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\AbstractUser;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\InvalidStateException;
use SocialiteProviders\Microsoft\Provider as MicrosoftProvider;
use Throwable;

trait ResolvesSocialiteUsers
{
    /**
     * @throws InvalidStateException
     * @throws Throwable
     */
    private function retrieveSocialUser(string $provider, ?string $redirectUrl = null): SocialiteUser
    {
        /** @var AbstractProvider $driver */
        $driver = Socialite::driver($provider);

        if ($redirectUrl !== null) {
            $driver->redirectUrl($redirectUrl);
        }

        try {
            $user = $driver->user();
        } catch (ClientException $e) {
            // invalid_grant blames the code (made up, reused or expired). A fault in our own setup answers otherwise.
            if (data_get(json_decode((string) $e->getResponse()->getBody(), true), 'error') === 'invalid_grant') {
                Log::warning('A provider refused a sign-in code', ['provider' => $provider, 'message' => $e->getMessage()]);

                throw new InvalidStateException(message: $e->getMessage(), code: $e->getCode(), previous: $e);
            }

            throw $e;
        }

        if ($driver instanceof MicrosoftProvider && $user instanceof AbstractUser) {
            $user->setRaw([...$user->getRaw(), 'tid' => $driver->getClaims()?->tid]);
        }

        return $user;
    }

    private function parseProviderError(string $exceptionMessage, SocialiteProvider $provider): string
    {
        $errorPatterns = [
            'invalid_request' => __('auth.provider.invalid_request'),
            'access_denied' => __('auth.provider.access_denied'),
        ];

        foreach ($errorPatterns as $pattern => $message) {
            if (str_contains($exceptionMessage, $pattern)) {
                return $message;
            }
        }

        return __('auth.provider.failed', ['provider' => $provider->label()]);
    }
}

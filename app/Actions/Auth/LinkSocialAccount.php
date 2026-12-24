<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\SocialiteProvider;
use App\Models\User;
use App\Models\UserSocialAccount;
use App\Notifications\Auth\SignInAccountChanged;
use App\Support\Auth\AuthenticationSession;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The caller settles both proofs first: a fresh sign-in or identity check for
 * the user, and a completed OAuth round trip for the provider identity, bound
 * to the operation grant this consumes.
 */
final readonly class LinkSocialAccount
{
    public function __construct(private RememberSocialAccountEmail $rememberSocialAccountEmail) {}

    public function execute(User $user, SocialiteProvider $provider, string $providerId, ?string $email): UserSocialAccount
    {
        $account = DB::transaction(function () use ($user, $provider, $providerId, $email): UserSocialAccount {
            $lockedUser = User::query()->whereKey($user->getKey())->lockForUpdate()->first();

            if (! $lockedUser instanceof User) {
                throw ValidationException::withMessages([
                    'identity' => [__('auth.confirm.required')],
                ]);
            }

            // An unverified address may belong to someone else.
            if (! $lockedUser->hasVerifiedEmail()) {
                throw ValidationException::withMessages([
                    'identity' => [__('auth.link.email_unverified')],
                ]);
            }

            $existing = UserSocialAccount::query()
                ->identifiedBy($provider->value, $providerId)
                ->first();

            if ($existing instanceof UserSocialAccount && $existing->user_id !== $lockedUser->getKey()) {
                throw $this->alreadyLinked($provider);
            }

            AuthenticationSession::consumeOperation($lockedUser, 'link_provider', $provider->value.':'.$providerId);

            if ($existing instanceof UserSocialAccount) {
                $this->rememberSocialAccountEmail->execute($existing, $email);

                return $existing;
            }

            try {
                return $lockedUser->socialAccounts()->create([
                    'provider_name' => $provider->value,
                    'provider_id' => $providerId,
                    'email' => $email,
                ]);
            } catch (UniqueConstraintViolationException) {
                throw $this->alreadyLinked($provider);
            }
        });

        if ($account->wasRecentlyCreated) {
            rescue(fn () => $user->notify(new SignInAccountChanged($provider, $account->label(), connected: true)));
        }

        return $account;
    }

    private function alreadyLinked(SocialiteProvider $provider): ValidationException
    {
        return ValidationException::withMessages([
            'identity' => [__('auth.link.already_linked', ['provider' => $provider->label()])],
        ]);
    }
}

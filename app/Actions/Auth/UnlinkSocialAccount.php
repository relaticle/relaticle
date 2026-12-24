<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\SocialiteProvider;
use App\Models\User;
use App\Models\UserSocialAccount;
use App\Notifications\Auth\SignInAccountChanged;
use App\Support\Auth\AuthenticationSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class UnlinkSocialAccount
{
    public function execute(User $user, UserSocialAccount $account): void
    {
        DB::transaction(function () use ($user, $account): void {
            // The row lock keeps two concurrent removals from leaving no way to sign in.
            $lockedUser = User::query()->whereKey($user->getKey())->lockForUpdate()->first();

            abort_unless($lockedUser instanceof User && $account->user_id === $lockedUser->getKey(), 403);

            if (! $lockedUser->canSignInWithout($account)) {
                throw ValidationException::withMessages([
                    'identity' => [__('auth.link.last_method')],
                ]);
            }

            AuthenticationSession::consumeOperation($lockedUser, 'unlink_provider', (string) $account->getKey());

            $account->delete();

            $lockedUser->notify(new SignInAccountChanged(SocialiteProvider::from($account->provider_name), $account->label(), connected: false));
        });
    }
}

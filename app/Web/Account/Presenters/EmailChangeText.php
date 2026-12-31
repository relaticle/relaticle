<?php

declare(strict_types=1);

namespace App\Web\Account\Presenters;

use App\Models\User;
use App\Models\UserSocialAccount;

final readonly class EmailChangeText
{
    public static function for(User $user, string $email): string
    {
        $text = __('auth.confirm.email_change_description', ['email' => $email]);

        $accounts = $user->socialAccounts()->available()->oldest()->get()
            ->map(static fn (UserSocialAccount $account): string => $account->label())
            ->unique();

        return $accounts->isEmpty()
            ? $text
            : $text.' '.__('auth.confirm.email_change_sign_in_accounts', ['accounts' => $accounts->join(', ', ' '.__('auth.confirm.and').' ')]);
    }
}

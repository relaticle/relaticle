<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\UserSocialAccount;

final readonly class RememberSocialAccountEmail
{
    public function execute(UserSocialAccount $account, ?string $email): void
    {
        if (blank($email)) {
            return;
        }

        $account->update(['email' => $email]);
    }
}

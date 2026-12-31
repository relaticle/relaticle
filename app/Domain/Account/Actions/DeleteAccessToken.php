<?php

declare(strict_types=1);

namespace App\Domain\Account\Actions;

use App\Models\PersonalAccessToken;
use App\Models\User;

final readonly class DeleteAccessToken
{
    public function execute(User $user, PersonalAccessToken $token): void
    {
        abort_unless($token->tokenable()->is($user), 403);

        $token->delete();
    }
}

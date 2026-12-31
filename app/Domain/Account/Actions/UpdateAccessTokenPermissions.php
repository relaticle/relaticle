<?php

declare(strict_types=1);

namespace App\Domain\Account\Actions;

use App\Models\PersonalAccessToken;
use App\Models\User;

final readonly class UpdateAccessTokenPermissions
{
    /**
     * @param  list<string>  $permissions
     */
    public function execute(User $user, PersonalAccessToken $token, array $permissions): void
    {
        abort_unless($token->tokenable()->is($user), 403);

        $token->update([
            'abilities' => array_values(array_intersect($permissions, $user->grantableTokenPermissions($token->workspace_id))),
        ]);
    }
}

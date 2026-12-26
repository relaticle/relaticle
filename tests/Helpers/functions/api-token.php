<?php

declare(strict_types=1);

use App\Models\PersonalAccessToken;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

/** @param list<string> $abilities */
function actingWithToken(User $user, array $abilities = []): User
{
    Sanctum::actingAs($user, $abilities);

    return $user->withAccessToken(new PersonalAccessToken([
        'abilities' => $abilities,
        'workspace_id' => $user->currentWorkspace?->getKey(),
    ]));
}

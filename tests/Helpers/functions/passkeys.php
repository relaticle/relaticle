<?php

declare(strict_types=1);

use App\Models\User;
use Laravel\Passkeys\Passkey;

function createPasskey(User $user, string $name = 'Key'): Passkey
{
    return Passkey::create([
        'user_id' => $user->id,
        'name' => $name,
        'credential_id' => 'cred-'.uniqid(),
        'credential' => [],
    ]);
}

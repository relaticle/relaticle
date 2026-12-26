<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Http;

use App\Models\Workspace;
use App\Support\EmailAddress;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

final readonly class UnsubscribeLink
{
    private const string PURPOSE = 'sequences.unsubscribe';

    public static function for(Workspace $workspace, string $address): string
    {
        $sealed = Crypt::encryptString((string) json_encode(['p' => self::PURPOSE, 'w' => $workspace->id, 'a' => EmailAddress::canonicalize($address)]));

        return route('sequences.unsubscribe.show', ['token' => rtrim(strtr($sealed, '+/', '-_'), '=')]);
    }

    /** @return array{workspace_id: string, address: string}|null */
    public static function read(string $token): ?array
    {
        try {
            $payload = json_decode(Crypt::decryptString(strtr($token, '-_', '+/')), true);
        } catch (DecryptException) {
            return null;
        }
        if (! is_array($payload) || ($payload['p'] ?? null) !== self::PURPOSE || ! is_string($payload['w'] ?? null) || ! is_string($payload['a'] ?? null)) {
            return null;
        }

        return ['workspace_id' => $payload['w'], 'address' => $payload['a']];
    }
}

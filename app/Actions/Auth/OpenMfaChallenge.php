<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\User;
use App\Support\Auth\AuthenticationSession;

/**
 * The second step of the sign-in under way, or null when nobody started one. Drops a sign-in that can no longer be finished.
 */
final readonly class OpenMfaChallenge
{
    /**
     * @return array{account: ?string, expired: bool}|null
     */
    public function execute(): ?array
    {
        $pending = AuthenticationSession::pending();
        $user = $pending === [] ? null : User::query()->find($pending['user_id']);

        if ($user instanceof User && AuthenticationSession::isValidFor($user) && $user->hasEnabledTwoFactorAuthentication()) {
            return ['account' => $user->email, 'expired' => false];
        }

        AuthenticationSession::clear();

        return $pending !== [] || session('errors')?->hasAny(['code', 'recovery_code'])
            ? ['account' => null, 'expired' => true]
            : null;
    }
}

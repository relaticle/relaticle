<?php

declare(strict_types=1);

namespace App\Web\Account\Controllers;

use App\Models\User;
use App\Support\Auth\AuthenticationSession;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;

final readonly class RecoveryCodeController
{
    public function index(#[CurrentUser] User $user): JsonResponse
    {
        AuthenticationSession::consumeOperation($user, 'manage_mfa', 'show_recovery_codes');

        return response()->json(['recoveryCodes' => $user->recoveryCodes()]);
    }

    public function store(#[CurrentUser] User $user, GenerateNewRecoveryCodes $generate): JsonResponse
    {
        AuthenticationSession::consumeOperation($user, 'manage_mfa', 'regenerate_recovery_codes');
        $generate($user);

        return response()->json(['recoveryCodes' => $user->refresh()->recoveryCodes()]);
    }
}

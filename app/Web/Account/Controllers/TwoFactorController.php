<?php

declare(strict_types=1);

namespace App\Web\Account\Controllers;

use App\Actions\Auth\ConfirmMfaEnrollment;
use App\Domain\Account\Actions\StartMfaEnrollment;
use App\Models\User;
use App\Support\Auth\AuthenticationSession;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;

final readonly class TwoFactorController
{
    public function store(#[CurrentUser] User $user, StartMfaEnrollment $start): JsonResponse
    {
        AuthenticationSession::consumeOperation($user, 'manage_mfa', 'enable');

        return response()->json(['enrollment' => $start->execute($user)]);
    }

    public function update(Request $request, #[CurrentUser] User $user, ConfirmMfaEnrollment $confirm): JsonResponse
    {
        ['secret' => $secret, 'code' => $code] = $request->validate(
            ['secret' => ['required', 'string'], 'code' => ['required', 'string']],
            attributes: ['code' => mb_strtolower(__('profile.sections.mfa.code_label'))],
        );

        $confirm->execute($user, $secret, $code);

        return response()->json(['recoveryCodes' => $user->refresh()->recoveryCodes()]);
    }

    public function destroy(#[CurrentUser] User $user, DisableTwoFactorAuthentication $disable): RedirectResponse
    {
        AuthenticationSession::consumeOperation($user, 'manage_mfa', 'disable');
        $disable($user);

        Inertia::flash('toast', ['status' => 'success', 'title' => __('profile.sections.mfa.disabled_notification')]);

        return back();
    }
}

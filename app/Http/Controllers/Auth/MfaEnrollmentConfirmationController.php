<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\ConfirmMfaEnrollment;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\TwoFactorConfirmedResponse;
use Laravel\Fortify\Fortify;

final readonly class MfaEnrollmentConfirmationController
{
    public function __construct(private ConfirmMfaEnrollment $confirmMfaEnrollment) {}

    public function store(Request $request): TwoFactorConfirmedResponse
    {
        $user = $request->user();
        $code = $request->input('code');

        throw_unless($user instanceof User && is_string($code) && filled($user->two_factor_secret), ValidationException::withMessages([
            'code' => __('profile.sections.mfa.code_invalid'),
        ]));

        $this->confirmMfaEnrollment->execute($user, Fortify::currentEncrypter()->decrypt($user->two_factor_secret), $code);

        return resolve(TwoFactorConfirmedResponse::class);
    }
}

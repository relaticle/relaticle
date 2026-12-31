<?php

declare(strict_types=1);

namespace App\Domain\Account\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Fortify;

final readonly class StartMfaEnrollment
{
    public function __construct(private EnableTwoFactorAuthentication $enable) {}

    /**
     * @return array{qrCode: string, secret: string}|null null when it is on already, so a second tab never replaces the secret in use
     */
    public function execute(User $user): ?array
    {
        return DB::transaction(function () use ($user): ?array {
            $lockedUser = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            if ($lockedUser->hasEnabledTwoFactorAuthentication()) {
                return null;
            }

            ($this->enable)($lockedUser, force: true);

            return [
                'qrCode' => $lockedUser->twoFactorQrCodeSvg(),
                'secret' => Fortify::currentEncrypter()->decrypt((string) $lockedUser->two_factor_secret),
            ];
        });
    }
}

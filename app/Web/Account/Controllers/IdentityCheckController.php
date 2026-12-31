<?php

declare(strict_types=1);

namespace App\Web\Account\Controllers;

use App\Enums\SocialiteProvider;
use App\Models\User;
use App\Web\Account\Requests\IdentityCheckRequest;
use App\Web\Account\Support\IdentityCheck;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

final readonly class IdentityCheckController
{
    public function store(IdentityCheckRequest $request, #[CurrentUser] User $user, IdentityCheck $check): JsonResponse
    {
        $isProven = $check->begin($user, $request->change(), $request->target());

        if ($request->has('password')) {
            $check->confirmWithPassword($user, $request->safe(['password', 'code', 'recovery_code']));

            return response()->json(['isProven' => true]);
        }

        $provider = $request->enum('provider', SocialiteProvider::class);

        if ($provider instanceof SocialiteProvider) {
            $check->rememberForReturn($user, $request->change(), $request->target());

            return response()->json(['url' => route('auth.socialite.confirm.redirect', ['provider' => $provider->value])]);
        }

        return response()->json(['isProven' => $isProven]);
    }
}

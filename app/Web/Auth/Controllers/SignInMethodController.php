<?php

declare(strict_types=1);

namespace App\Web\Auth\Controllers;

use App\Web\Auth\Requests\SignInMethodRequest;
use App\Web\Auth\Support\SignInMethods;
use Illuminate\Http\JsonResponse;

final readonly class SignInMethodController
{
    public function store(SignInMethodRequest $request, SignInMethods $methods): JsonResponse
    {
        return response()->json($methods->answer($request->email(), $request->address()));
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\AuthenticatePasskey;
use App\Support\Auth\PasskeyChallenge;
use Illuminate\Http\JsonResponse;
use Laravel\Passkeys\Actions\GenerateVerificationOptions;
use Laravel\Passkeys\Http\Requests\PasskeyVerificationRequest;
use Laravel\Passkeys\Support\WebAuthn;

final readonly class PasskeySessionController
{
    public function __construct(private AuthenticatePasskey $authenticatePasskey) {}

    public function index(GenerateVerificationOptions $generate): JsonResponse
    {
        $options = $generate();

        PasskeyChallenge::remember($options);

        return response()->json([
            'options' => WebAuthn::toBrowserArray($options),
        ]);
    }

    public function store(PasskeyVerificationRequest $request): JsonResponse
    {
        $next = $this->authenticatePasskey->execute(
            $request->credential(),
            PasskeyChallenge::pull(),
        );

        return response()->json(['redirect' => $next]);
    }
}

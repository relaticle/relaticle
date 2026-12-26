<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\PersonalAccessToken;
use App\Support\Http\RequestAbility;
use Closure;
use Illuminate\Http\Request;
use Laravel\Passport\AccessToken as PassportAccessToken;
use Laravel\Sanctum\Exceptions\MissingAbilityException;
use Symfony\Component\HttpFoundation\Response;

final readonly class EnsureTokenHasAbility
{
    /**
     * @throws MissingAbilityException
     */
    public function handle(Request $request, Closure $next, string ...$abilities): Response
    {
        $token = $request->user()?->currentAccessToken();

        // SetApiWorkspaceContext refuses a request without a token, so only an unsaved one gets past here.
        if (! $this->carriesAbilities($token)) {
            return $next($request);
        }

        // An upsert may create or update, so its route names both and the token must hold
        // each; deciding after the match would make the 403 an existence oracle.
        foreach ($abilities ?: [RequestAbility::for($request)] as $ability) {
            throw_unless($token->can($ability), MissingAbilityException::class, [$ability]);
        }

        return $next($request);
    }

    /** @phpstan-assert-if-true PassportAccessToken<mixed>|PersonalAccessToken $token */
    private function carriesAbilities(?object $token): bool
    {
        return $token instanceof PassportAccessToken
            || ($token instanceof PersonalAccessToken && $token->getKey());
    }
}

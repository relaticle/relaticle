<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Marketing\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Neither ProvideMarkdownResponse's HTML variant nor DocResponder sets `Vary: Accept`, and a shared
// cache keyed on the URL alone would then replay one variant to a client that asked for the other.
final readonly class AddVaryAcceptHeader
{
    public function handle(Request $request, Closure $next): mixed
    {
        $response = $next($request);

        if ($response instanceof Response && ! in_array('Accept', $response->getVary(), true)) {
            $response->setVary('Accept', replace: false);
        }

        return $response;
    }
}

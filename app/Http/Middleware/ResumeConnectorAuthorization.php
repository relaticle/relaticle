<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class ResumeConnectorAuthorization
{
    public const string SESSION_KEY = 'mcp.oauth.resume_url';

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $url = $request->session()->pull(self::SESSION_KEY);

        if (! is_string($url)) {
            return $next($request);
        }

        // Without Passport's own flag, a request with prompt=login would sign the person out again.
        $request->session()->put('promptedForLogin', true);

        return redirect()->to($url);
    }
}

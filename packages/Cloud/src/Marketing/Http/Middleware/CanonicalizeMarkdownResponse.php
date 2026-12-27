<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Marketing\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Relaticle\Cloud\Marketing\Support\LocalizedUrl;
use Symfony\Component\HttpFoundation\Response;

// Runs outside ProvideMarkdownResponse, which hardcodes `noindex` for the AI crawlers it answers
// and replays its cache without rendering the page that knows its canonical URL.
final readonly class CanonicalizeMarkdownResponse
{
    public function handle(Request $request, Closure $next): mixed
    {
        $response = $next($request);

        if (! $response instanceof Response || ! $response->isOk() || ! str_starts_with((string) $response->headers->get('Content-Type'), 'text/markdown')) {
            return $response;
        }

        $response->headers->set('Link', '<'.LocalizedUrl::canonical().'>; rel="canonical"');

        if (! LocalizedUrl::isListingSearch()) {
            $response->headers->remove('X-Robots-Tag');
        }

        return $response;
    }
}

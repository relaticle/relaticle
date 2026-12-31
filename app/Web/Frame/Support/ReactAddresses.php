<?php

declare(strict_types=1);

namespace App\Web\Frame\Support;

use App\Models\Workspace;
use Closure;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\Str;

/**
 * The pages React draws: the routes that name a controller for `react.pages`.
 */
final readonly class ReactAddresses
{
    public function __construct(private Router $router) {}

    /**
     * @return list<string> patterns a script matches a path with
     */
    public function of(Workspace $workspace): array
    {
        return $this->patterns($workspace, static fn (string $controller): bool => true);
    }

    /**
     * The ones a link in the frame visits. A standalone page has a script of its own, so it loads its document like a page of
     * the old panel.
     *
     * @return list<string>
     */
    public function visitedFrom(Workspace $workspace): array
    {
        return $this->patterns($workspace, static fn (string $controller): bool => ! is_subclass_of($controller, StandalonePage::class));
    }

    /**
     * @param  Closure(string): bool  $isWanted
     * @return list<string>
     */
    private function patterns(Workspace $workspace, Closure $isWanted): array
    {
        return array_values(collect($this->router->getRoutes()->getRoutesByName())
            ->filter(static fn (Route $route): bool => array_any(
                $route->middleware(),
                static fn (string $middleware): bool => str_starts_with($middleware, 'react.pages:') && $isWanted(Str::before(Str::after($middleware, ':'), ',')),
            ))
            ->map(fn (Route $route): string => $this->pattern($route, $workspace))
            ->all());
    }

    private function pattern(Route $route, Workspace $workspace): string
    {
        $path = rtrim((string) parse_url(url('/'), PHP_URL_PATH), '/').'/'.str_replace('{tenant}', $workspace->slug, $route->uri());

        // `import` in the place of a record is the page that imports them, never a record.
        return '^'.preg_replace(['~/\{\w+\?\}~', '~\{\w+\}~'], ['(?:/[^/]+)?', '(?!import$)[^/]+'], $path).'$';
    }
}

<?php

declare(strict_types=1);

namespace App\Web\Frame\Support;

use App\Models\Workspace;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;

/**
 * The pages React draws: the routes that name a controller for `react.pages`. A link to one of them is a visit, and a link to
 * any other page loads its own document.
 */
final readonly class ReactAddresses
{
    public function __construct(private Router $router) {}

    /**
     * @return list<string> patterns a script matches a path with
     */
    public function of(Workspace $workspace): array
    {
        return array_values(collect($this->router->getRoutes()->getRoutesByName())
            ->filter(static fn (Route $route): bool => array_any($route->middleware(), static fn (string $middleware): bool => str_starts_with($middleware, 'react.pages:')))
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

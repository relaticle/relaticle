<?php

declare(strict_types=1);

namespace App\Web\Frame\Support;

use App\Models\Workspace;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;

/**
 * The pages a link in the frame visits without a new document. A standalone page has a document and a script of its own.
 */
final readonly class ReactAddresses
{
    public function __construct(private Router $router) {}

    /**
     * @return list<string> patterns a script matches a path with
     */
    public function visitedFrom(Workspace $workspace): array
    {
        return array_values(collect($this->router->getRoutes()->getRoutesByName())
            ->filter(static fn (Route $route): bool => in_array('react.pages', $route->middleware(), true) && in_array('workspace', $route->middleware(), true))
            ->reject(static fn (Route $route): bool => is_subclass_of((string) $route->getControllerClass(), StandalonePage::class))
            ->map(fn (Route $route): string => $this->pattern($route, $workspace))
            ->all());
    }

    private function pattern(Route $route, Workspace $workspace): string
    {
        $path = rtrim((string) parse_url(url('/'), PHP_URL_PATH), '/').'/'.str_replace('{workspace}', $workspace->slug, $route->uri());

        // `import` in the place of a record is the page that imports them, never a record.
        return '^'.preg_replace(['~/\{\w+\?\}~', '~\{\w+\}~'], ['(?:/[^/]+)?', '(?!import$)[^/]+'], $path).'$';
    }
}

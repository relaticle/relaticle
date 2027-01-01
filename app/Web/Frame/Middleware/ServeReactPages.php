<?php

declare(strict_types=1);

namespace App\Web\Frame\Middleware;

use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use App\Web\Frame\Support\StandalonePage;
use App\Web\Frame\ViewModels\FrameViewModel;
use App\Web\Frame\ViewModels\StandaloneViewModel;
use App\Web\Frame\ViewModels\WaitingNoticesViewModel;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Inertia\Inertia;
use Inertia\Middleware as InertiaMiddleware;
use Symfony\Component\HttpFoundation\Response;

/**
 * `react.pages` is for a route that answers with a page. What a page sends or reads goes through `inertia`.
 */
final readonly class ServeReactPages
{
    public function __construct(private InertiaMiddleware $inertia, private CurrentWorkspace $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();

        return $this->answer($request, $next, (string) ($route instanceof Route ? $route->getControllerClass() : null));
    }

    /**
     * A page in place of the one the address names.
     *
     * @param  class-string  $controller
     * @param  array<string, mixed>  $given
     */
    public function show(Request $request, string $controller, string $method = 'show', array $given = []): Response
    {
        return $this->answer(
            $request,
            static fn (Request $request): Response => Router::toResponse($request, app()->call("{$controller}@{$method}", $given)),
            $controller,
        );
    }

    private function answer(Request $request, Closure $page, string $controller): Response
    {
        $isStandalone = is_subclass_of($controller, StandalonePage::class);

        if ($isStandalone) {
            Inertia::share(resolve(StandaloneViewModel::class));
        } elseif ($request->user() instanceof User && $this->current->get() instanceof Workspace) {
            Inertia::share(resolve(FrameViewModel::class));
        }

        Inertia::share(resolve(WaitingNoticesViewModel::class));

        $response = $this->inertia->handle($request, static function (Request $request) use ($page, $isStandalone): Response {
            if ($isStandalone) {
                Inertia::setRootView('standalone');
            }

            return $page($request);
        });

        // So Back asks the server, which knows that the member signed out or that a token was used.
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }
}

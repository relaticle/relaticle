<?php

declare(strict_types=1);

namespace App\Web\Frame\Middleware;

use App\Features\ReactPages;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use App\Web\Frame\Presenters\WaitingNotices;
use App\Web\Frame\Support\StandalonePage;
use App\Web\Frame\ViewModels\FrameViewModel;
use App\Web\Frame\ViewModels\StandaloneViewModel;
use App\Web\Records\Enums\RecordPage;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Inertia\Inertia;
use Inertia\Middleware as InertiaMiddleware;
use Inertia\Response as Page;
use Laravel\Pennant\Feature;
use Sentry\State\Scope;
use Symfony\Component\HttpFoundation\Response;

use function Sentry\configureScope;

/**
 * `react.pages` guards the routes only React calls. `react.pages:<controller>,<method>,<records>` on a page of the old panel
 * answers with that controller instead.
 */
final readonly class ServeReactPages
{
    public function __construct(private InertiaMiddleware $inertia, private CurrentWorkspace $current, private WaitingNotices $notices) {}

    /**
     * @param  array<string, mixed>  $given  what the controller gets besides the route, from a caller that is no route
     */
    public function handle(Request $request, Closure $next, ?string $controller = null, string $method = 'index', ?string $records = null, array $given = []): Response
    {
        $isReact = Feature::for($this->current->get())->active(ReactPages::class);

        configureScope(fn (Scope $scope): Scope => $scope->setTag('ui', $isReact ? 'react' : 'filament'));

        if (! $isReact) {
            // An open React page then asks for a reload.
            abort_if($controller === null, Response::HTTP_GONE);

            return $next($request);
        }

        // A page of the old panel cannot hold this one. Livewire opens an answer that is no HTML as a new document.
        if ($controller !== null && $request->hasHeader('X-Livewire-Navigate')) {
            return response()->noContent();
        }

        if ($controller === null) {
            return $this->inertia->handle($request, $next);
        }

        $isStandalone = is_subclass_of($controller, StandalonePage::class);

        if ($isStandalone) {
            Inertia::share(resolve(StandaloneViewModel::class));
        } elseif ($request->user() instanceof User && $this->current->get() instanceof Workspace) {
            Inertia::share(resolve(FrameViewModel::class));
        }

        $response = $this->inertia->handle($request, function (Request $request) use ($controller, $method, $records, $given, $isStandalone): Response {
            if ($isStandalone) {
                Inertia::setRootView('standalone');
            }

            $page = app()->call("{$controller}@{$method}", [...($request->route()?->parametersWithoutNulls() ?? []), ...($records === null ? [] : ['records' => RecordPage::from($records)]), ...$given]);

            // A visit from inside the page, a link fetched ahead of a click and a redirect leave them for the next document.
            if ($page instanceof Page && ! $request->inertia() && ! $request->prefetch() && ($waiting = $this->notices->pull()) !== []) {
                Inertia::flash('waiting', $waiting);
            }

            return Router::toResponse($request, $page);
        });

        // So Back asks the server, which knows that the member signed out or that a token was used.
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }
}

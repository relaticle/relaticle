<?php

declare(strict_types=1);

namespace App\Web\Frame\Middleware;

use App\Features\ReactPages;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use App\Web\Frame\Presenters\WaitingNotices;
use App\Web\Frame\ViewModels\FrameViewModel;
use App\Web\Records\Enums\RecordPage;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Inertia\Inertia;
use Inertia\Middleware as InertiaMiddleware;
use Laravel\Pennant\Feature;
use Symfony\Component\HttpFoundation\Response;

/**
 * `react.pages` guards the routes only React calls. `react.pages:<controller>,<method>,<records>` on a page of the old panel
 * answers with that controller instead.
 */
final readonly class ServeReactPages
{
    public function __construct(private InertiaMiddleware $inertia, private CurrentWorkspace $current, private WaitingNotices $notices) {}

    public function handle(Request $request, Closure $next, ?string $controller = null, string $method = 'index', ?string $records = null): Response
    {
        if (! Feature::for($this->current->get())->active(ReactPages::class)) {
            abort_if($controller === null, 404);

            return $next($request);
        }

        if ($controller !== null && $request->user() instanceof User && $this->current->get() instanceof Workspace) {
            Inertia::share(resolve(FrameViewModel::class));

            // A visit from inside the page, or a link fetched ahead of a click, leaves them for the next document.
            if ($request->headers->get('Sec-Fetch-Dest') === 'document' && ($waiting = $this->notices->pull()) !== []) {
                Inertia::flash('waiting', $waiting);
            }
        }

        return $this->inertia->handle($request, $controller === null ? $next : fn (Request $request): Response => Router::toResponse(
            $request,
            app()->call("{$controller}@{$method}", [...$request->route()->parametersWithoutNulls(), ...($records === null ? [] : ['records' => RecordPage::from($records)])]),
        ));
    }
}

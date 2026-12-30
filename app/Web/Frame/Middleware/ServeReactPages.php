<?php

declare(strict_types=1);

namespace App\Web\Frame\Middleware;

use App\Features\ReactPages;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use App\Web\Frame\Presenters\PageFrame;
use App\Web\Frame\Presenters\WaitingNotices;
use App\Web\Records\Controllers\RecordPageController;
use App\Web\Records\Enums\RecordPage;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Inertia\Inertia;
use Inertia\Middleware as InertiaMiddleware;
use Laravel\Pennant\Feature;
use Symfony\Component\HttpFoundation\Response;

final readonly class ServeReactPages
{
    public function __construct(private InertiaMiddleware $inertia, private CurrentWorkspace $current, private PageFrame $frame, private WaitingNotices $notices) {}

    public function handle(Request $request, Closure $next, ?string $records = null, ?string $page = null): Response
    {
        if (! Feature::for($this->current->get())->active(ReactPages::class)) {
            abort_if($page === null, 404);

            return $next($request);
        }

        $user = $request->user();
        $workspace = $this->current->get();

        if ($page !== null && $user instanceof User && $workspace instanceof Workspace) {
            Inertia::share($this->frame->props($request, $user, $workspace));

            // A visit from inside the page, or a link fetched ahead of a click, leaves them for the next document.
            if ($request->headers->get('Sec-Fetch-Dest') === 'document' && ($waiting = $this->notices->pull()) !== []) {
                Inertia::flash('waiting', $waiting);
            }
        }

        return $this->inertia->handle($request, $page === null ? $next : fn (Request $request): Response => Router::toResponse(
            $request,
            app()->call(RecordPageController::class."@{$page}", [...$request->route()->parametersWithoutNulls(), 'records' => RecordPage::from((string) $records)]),
        ));
    }
}

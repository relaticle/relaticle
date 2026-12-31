<?php

declare(strict_types=1);

namespace App\Web\Frame\Middleware;

use App\Features\ReactPages;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use App\Web\Boards\Controllers\BoardPageController;
use App\Web\Frame\Presenters\WaitingNotices;
use App\Web\Frame\ViewModels\FrameViewModel;
use App\Web\Home\Controllers\HomeController;
use App\Web\Notes\Controllers\NoteCardsController;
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
    /** The page without records of its own. */
    private const string HOME = 'home';

    public function __construct(private InertiaMiddleware $inertia, private CurrentWorkspace $current, private WaitingNotices $notices) {}

    public function handle(Request $request, Closure $next, ?string $records = null, ?string $page = null): Response
    {
        if (! Feature::for($this->current->get())->active(ReactPages::class)) {
            abort_if($page === null, 404);

            return $next($request);
        }

        if ($page !== null && $request->user() instanceof User && $this->current->get() instanceof Workspace) {
            Inertia::share(resolve(FrameViewModel::class));

            // A visit from inside the page, or a link fetched ahead of a click, leaves them for the next document.
            if ($request->headers->get('Sec-Fetch-Dest') === 'document' && ($waiting = $this->notices->pull()) !== []) {
                Inertia::flash('waiting', $waiting);
            }
        }

        return $this->inertia->handle($request, $page === null ? $next : fn (Request $request): Response => Router::toResponse(
            $request,
            app()->call(match (true) {
                $records === self::HOME => HomeController::class,
                $page === 'board' => BoardPageController::class,
                $page === 'cards' => NoteCardsController::class,
                default => RecordPageController::class,
            }.($page === 'show' ? '@show' : '@index'), [...$request->route()->parametersWithoutNulls(), ...($records === self::HOME ? [] : ['records' => RecordPage::from((string) $records)])]),
        ));
    }
}

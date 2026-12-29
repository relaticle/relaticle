<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Features\ReactCompanies;
use App\Http\Controllers\CompaniesController;
use App\Support\CurrentWorkspace;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Inertia\Middleware as InertiaMiddleware;
use Laravel\Pennant\Feature;
use Symfony\Component\HttpFoundation\Response;

final readonly class ServeReactCompanies
{
    public function __construct(private InertiaMiddleware $inertia, private CurrentWorkspace $current) {}

    public function handle(Request $request, Closure $next, ?string $page = null): Response
    {
        if (! Feature::for($this->current->get())->active(ReactCompanies::class)) {
            abort_if($page === null, 404);

            return $next($request);
        }

        return $this->inertia->handle($request, $page === null ? $next : fn (Request $request): Response => Router::toResponse(
            $request,
            app()->call(CompaniesController::class."@{$page}", $request->route()->parametersWithoutNulls()),
        ));
    }
}

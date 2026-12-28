<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Features\ReactCompanies;
use App\Http\Controllers\CompaniesController;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Inertia\Middleware as InertiaMiddleware;
use Laravel\Pennant\Feature;
use Symfony\Component\HttpFoundation\Response;

final readonly class ServeReactCompanies
{
    public function __construct(private InertiaMiddleware $inertia) {}

    public function handle(Request $request, Closure $next, ?string $page = null): Response
    {
        if (! Feature::for(Filament::getTenant())->active(ReactCompanies::class)) {
            abort_if($page === null, 404);

            return $next($request);
        }

        return $this->inertia->handle($request, $page === null ? $next : fn (Request $request): Response => Router::toResponse(
            $request,
            app()->call(CompaniesController::class."@{$page}", $request->route()->parametersWithoutNulls()),
        ));
    }
}

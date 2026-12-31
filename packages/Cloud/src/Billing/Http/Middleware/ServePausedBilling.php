<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Billing\Http\Middleware;

use App\Attributes\ActiveWorkspace;
use App\Contracts\Entitlements;
use App\Models\Workspace;
use App\Web\Frame\Middleware\ServeReactPages;
use Closure;
use Illuminate\Http\Request;
use Relaticle\Cloud\Billing\Http\Controllers\PausedBillingController;
use Symfony\Component\HttpFoundation\Response;

/**
 * The billing page of a paused workspace has no frame. It comes before `react.pages`, which knows one document for each address.
 */
final readonly class ServePausedBilling
{
    public function __construct(#[ActiveWorkspace] private Workspace $workspace, private Entitlements $entitlements, private ServeReactPages $pages) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        return $this->entitlements->allowsAccess($this->workspace)
            ? $next($request)
            : $this->pages->handle($request, $next, PausedBillingController::class);
    }
}

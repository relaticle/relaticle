<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Relaticle\CustomAttributes\Enums\CustomAttributesFeature;
use Relaticle\CustomAttributes\FeatureSystem\FeatureManager;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Symfony\Component\HttpFoundation\Response;

final class SetTenantContextMiddleware
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (FeatureManager::isEnabled(CustomAttributesFeature::SYSTEM_MULTI_TENANCY)) {
            TenantContextService::setFromFilamentTenant();
        }

        return $next($request);
    }
}

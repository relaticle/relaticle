<?php

declare(strict_types=1);

namespace Relaticle\Chat\Tools\CustomAttribute\Concerns;

use App\Models\CustomAttribute;
use Relaticle\CustomAttributes\Models\CustomAttribute as BaseCustomAttribute;
use Relaticle\CustomAttributes\Models\Scopes\ActivableScope;
use Relaticle\CustomAttributes\Services\TenantContextService;

trait ResolvesOwnedCustomAttribute
{
    /**
     * Resolve a custom attribute definition owned by the workspace, identified by its
     * entity type and machine code. Deactivated fields are included so they can
     * still be managed. Returns null when no matching field exists.
     */
    private function resolveOwnedCustomAttribute(int|string $workspaceId, string $entityType, string $code): ?BaseCustomAttribute
    {
        $previousTenantId = TenantContextService::explicitTenantId();
        TenantContextService::setTenantId($workspaceId);

        try {
            return CustomAttribute::query()
                ->withoutGlobalScope(ActivableScope::class)
                ->where('tenant_id', $workspaceId)
                ->where('entity_type', $entityType)
                ->where('code', $code)
                ->first();
        } finally {
            TenantContextService::setTenantId($previousTenantId);
        }
    }
}

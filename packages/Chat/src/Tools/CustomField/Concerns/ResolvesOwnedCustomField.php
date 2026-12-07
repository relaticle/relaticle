<?php

declare(strict_types=1);

namespace Relaticle\Chat\Tools\CustomField\Concerns;

use App\Models\CustomField;
use Relaticle\CustomAttributes\Models\CustomField as BaseCustomField;
use Relaticle\CustomAttributes\Models\Scopes\CustomFieldsActivableScope;
use Relaticle\CustomAttributes\Services\TenantContextService;

trait ResolvesOwnedCustomField
{
    /**
     * Resolve a custom field definition owned by the workspace, identified by its
     * entity type and machine code. Deactivated fields are included so they can
     * still be managed. Returns null when no matching field exists.
     */
    private function resolveOwnedCustomField(int|string $workspaceId, string $entityType, string $code): ?BaseCustomField
    {
        $previousTenantId = TenantContextService::getCurrentTenantId();
        TenantContextService::setTenantId($workspaceId);

        try {
            return CustomField::query()
                ->withoutGlobalScope(CustomFieldsActivableScope::class)
                ->where('tenant_id', $workspaceId)
                ->where('entity_type', $entityType)
                ->where('code', $code)
                ->first();
        } finally {
            TenantContextService::setTenantId($previousTenantId);
        }
    }
}

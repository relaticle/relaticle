<?php

declare(strict_types=1);

namespace Tests\Helpers;

use App\Models\CustomAttribute;

final class WorkspaceCustomAttribute
{
    public static function byCode(string $workspaceId, string $entityType, string $code): CustomAttribute
    {
        return CustomAttribute::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $workspaceId)
            ->where('entity_type', $entityType)
            ->where('code', $code)
            ->firstOrFail();
    }
}

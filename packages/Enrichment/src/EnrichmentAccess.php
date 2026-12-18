<?php

declare(strict_types=1);

namespace Relaticle\Enrichment;

use App\Enums\WorkspaceCapability;
use App\Models\User;

final readonly class EnrichmentAccess
{
    public static function offered(User $user, string $workspaceId): bool
    {
        return EnrichmentGate::allowance($workspaceId, $user) > 0
            && $user->hasWorkspaceCapability($workspaceId, WorkspaceCapability::RecordsView)
            && $user->hasWorkspaceCapability($workspaceId, WorkspaceCapability::RecordsUpdate);
    }
}

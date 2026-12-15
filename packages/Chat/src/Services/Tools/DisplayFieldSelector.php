<?php

declare(strict_types=1);

namespace Relaticle\Chat\Services\Tools;

use App\Models\CustomAttribute;
use App\Models\Workspace;
use Relaticle\CustomAttributes\Models\Scopes\TenantScope;

/**
 * Which custom attributes represent an entity in a chat display block: every active
 * field, in the workspace's own `sort_order`, as the Filament list and record page show them.
 *
 * The workspace is always passed explicitly, so the read filters by it instead of
 * whatever TenantScope finds bound in the queued chat job.
 */
final readonly class DisplayFieldSelector
{
    /**
     * @return list<CustomAttribute>
     */
    public function fields(Workspace $workspace, string $entityType): array
    {
        /** @var list<CustomAttribute> $fields */
        $fields = CustomAttribute::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('tenant_id', $workspace->getKey())
            ->where('entity_type', $entityType)
            ->active()
            // Choice values render through the option list, and this hydrates
            // many rows at once: lazy loading here trips strict mode.
            ->with('options')
            ->orderBy('sort_order')
            ->get()
            ->all();

        return $fields;
    }
}

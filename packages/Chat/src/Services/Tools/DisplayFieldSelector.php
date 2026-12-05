<?php

declare(strict_types=1);

namespace Relaticle\Chat\Services\Tools;

use App\Models\CustomField;
use App\Models\Workspace;

/**
 * Which custom fields represent an entity in a chat display block: every active
 * field, in the workspace's own `sort_order`, as the Filament list and record page show them.
 *
 * The workspace is always passed explicitly. This runs inside the queued chat job,
 * where no Filament tenant is bound and the package's TenantScope contributes nothing.
 */
final readonly class DisplayFieldSelector
{
    /**
     * @return list<CustomField>
     */
    public function fields(Workspace $workspace, string $entityType): array
    {
        /** @var list<CustomField> $fields */
        $fields = CustomField::query()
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

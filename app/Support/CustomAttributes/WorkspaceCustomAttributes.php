<?php

declare(strict_types=1);

namespace App\Support\CustomAttributes;

use App\Models\CustomAttribute;
use App\Models\CustomAttributeRelationship;
use App\Models\Workspace;
use Closure;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Relaticle\CustomAttributes\Facades\CustomAttributesType;

final class WorkspaceCustomAttributes
{
    /** @var array<string, Collection<int, CustomAttribute>> */
    private array $byTenant = [];

    /** @var array<string, array<string, array<string, mixed>>> */
    private array $derived = [];

    /**
     * @return Collection<int, CustomAttribute>
     */
    public function forEntity(Workspace|string $workspace, string $entityType): Collection
    {
        return $this->all($workspace)
            ->where('entity_type', $entityType)
            ->values();
    }

    /**
     * @param  Closure(): array<string, mixed>  $build
     * @return array<string, mixed>
     */
    public function remember(Workspace $workspace, string $key, Closure $build): array
    {
        return $this->derived[(string) $workspace->getKey()][$key] ??= $build();
    }

    /**
     * @return Collection<int, CustomAttribute>
     */
    public function linkFields(Workspace|string $workspace, string $entityType): Collection
    {
        return $this->all($workspace)
            ->where('entity_type', $entityType)
            ->filter(static fn (CustomAttribute $field): bool => $field->active && $field->relationshipDefinition() instanceof CustomAttributeRelationship)
            ->values();
    }

    public function forget(int|string $tenantId): void
    {
        unset($this->byTenant[(string) $tenantId], $this->derived[(string) $tenantId]);
    }

    /**
     * @return Collection<int, CustomAttribute>
     */
    private function all(Workspace|string $workspace): Collection
    {
        $tenantId = $workspace instanceof Workspace ? (string) $workspace->getKey() : $workspace;

        if (isset($this->byTenant[$tenantId])) {
            return $this->byTenant[$tenantId];
        }

        $fields = CustomAttribute::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->with(['options' => static fn (HasMany $options) => $options->withoutGlobalScopes()->where('tenant_id', $tenantId)])
            ->get();

        $fields
            ->filter(static fn (CustomAttribute $field): bool => CustomAttributesType::getFieldType($field->type)?->requiresRelationship === true)
            ->load(['fromEndDefinition', 'toEndDefinition']);

        return $this->byTenant[$tenantId] = $fields;
    }
}

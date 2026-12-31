<?php

declare(strict_types=1);

namespace App\Domain\Attributes\Queries;

use App\Enums\CrmEntity;
use App\Models\CustomAttribute;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * The attribute definitions of a workspace, the ones that are switched off included.
 */
final readonly class AttributesQuery
{
    /**
     * @return Collection<int, CustomAttribute>
     */
    public function for(Workspace $workspace, CrmEntity $entity): Collection
    {
        return $this->all($workspace)->where('entity_type', $entity->value)->orderBy('sort_order')->orderBy('id')->get();
    }

    /**
     * @return array<string, int> how many attributes each record type has
     */
    public function counts(Workspace $workspace): array
    {
        return $this->all($workspace)->toBase()->selectRaw('entity_type, count(*) as total')->groupBy('entity_type')->pluck('total', 'entity_type')->all();
    }

    public function find(Workspace $workspace, string $id): CustomAttribute
    {
        return $this->all($workspace)->findOrFail($id);
    }

    /**
     * @return Builder<CustomAttribute>
     */
    private function all(Workspace $workspace): Builder
    {
        return CustomAttribute::query()->withoutGlobalScopes()->where('tenant_id', $workspace->getKey());
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Records\Queries;

use App\Enums\CrmEntity;
use App\Models\Company;
use App\Models\People;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * The records of a workspace that have a page of their own, deleted ones included.
 */
final readonly class RecordsQuery
{
    public function find(Workspace $workspace, CrmEntity $entity, string $id): Company|People
    {
        return $this->in($workspace, $entity)->findOrFail($id);
    }

    public function findWithValues(Workspace $workspace, CrmEntity $entity, string $id): Company|People
    {
        return $this->find($workspace, $entity, $id)->load(self::relations($entity));
    }

    /**
     * @param  array<array-key, mixed>  $ids
     * @return Collection<int, Company>|Collection<int, People>
     */
    public function findMany(Workspace $workspace, CrmEntity $entity, array $ids): Collection
    {
        return $this->in($workspace, $entity)->findMany($ids);
    }

    /**
     * What a row and a page read besides the record itself.
     *
     * @return list<string>
     */
    public static function relations(CrmEntity $entity): array
    {
        return match ($entity) {
            CrmEntity::Company => ['accountOwner', 'media', 'domainValue', 'customAttributeValues.customAttribute.options'],
            CrmEntity::People => ['media', 'company.media', 'company.domainValue', 'customAttributeValues.customAttribute.options'],
            default => abort(404),
        };
    }

    /**
     * @return Builder<Company>|Builder<People>
     */
    private function in(Workspace $workspace, CrmEntity $entity): Builder
    {
        $query = match ($entity) {
            CrmEntity::Company => Company::withTrashed(),
            CrmEntity::People => People::withTrashed(),
            default => abort(404),
        };

        return $query->whereBelongsTo($workspace);
    }
}

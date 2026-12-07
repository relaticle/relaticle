<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\QueryBuilders;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Relaticle\CustomAttributes\Facades\Entities;
use Relaticle\CustomAttributes\Models\CustomField;
use Relaticle\CustomAttributes\Models\Scopes\ActivableScope;

/**
 * @template TModelClass of CustomField
 *
 * @extends Builder<TModelClass>
 */
final class CustomFieldQueryBuilder extends Builder
{
    /** @return CustomFieldQueryBuilder<TModelClass> */
    public function forType(string $type): self
    {
        return $this->where('type', $type);
    }

    /** @return CustomFieldQueryBuilder<TModelClass> */
    public function forEntity(string $model): self
    {
        $entityType = (Entities::getEntity($model)?->getAlias()) ?? $model;

        return $this->where('entity_type', $entityType);
    }

    /** @return CustomFieldQueryBuilder<TModelClass> */
    public function forMorphEntity(string $entity): self
    {
        $entityType = (Entities::getEntity($entity)?->getAlias()) ?? $entity;

        return $this->where('entity_type', $entityType);
    }

    /** @return CustomFieldQueryBuilder<TModelClass> */
    public function searchable(): self
    {
        return $this->whereJsonContains('settings->searchable', true);
    }

    /** @return CustomFieldQueryBuilder<TModelClass> */
    public function active(): self
    {
        return $this->where('active', true);
    }

    /**
     * Loads what relationshipDefinition() reads, so a list of fields answers it with no query per field.
     *
     * @return CustomFieldQueryBuilder<TModelClass>
     */
    public function withRelationshipDefinition(): self
    {
        return $this->afterQuery(function (mixed $fields): void {
            if (! $fields instanceof Collection) {
                return;
            }

            $fields
                ->filter(fn (Model $field): bool => $field instanceof CustomField && $field->requiresRelationship())
                ->load(['fromEndDefinition', 'toEndDefinition']);
        });
    }

    /** @return CustomFieldQueryBuilder<TModelClass> */
    public function withDeactivated(bool $withDeactivated = true): self
    {
        if (! $withDeactivated) {
            return $this;
        }

        return $this->withoutGlobalScope(ActivableScope::class);
    }
}

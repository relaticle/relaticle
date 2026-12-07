<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\QueryBuilders;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Relaticle\CustomAttributes\Facades\Entities;
use Relaticle\CustomAttributes\Models\CustomAttribute;
use Relaticle\CustomAttributes\Models\Scopes\ActivableScope;

/**
 * @template TModelClass of CustomAttribute
 *
 * @extends Builder<TModelClass>
 */
final class CustomAttributeQueryBuilder extends Builder
{
    /** @return CustomAttributeQueryBuilder<TModelClass> */
    public function forType(string $type): self
    {
        return $this->where('type', $type);
    }

    /** @return CustomAttributeQueryBuilder<TModelClass> */
    public function forEntity(string $model): self
    {
        $entityType = (Entities::getEntity($model)?->getAlias()) ?? $model;

        return $this->where('entity_type', $entityType);
    }

    /** @return CustomAttributeQueryBuilder<TModelClass> */
    public function forMorphEntity(string $entity): self
    {
        $entityType = (Entities::getEntity($entity)?->getAlias()) ?? $entity;

        return $this->where('entity_type', $entityType);
    }

    /** @return CustomAttributeQueryBuilder<TModelClass> */
    public function searchable(): self
    {
        return $this->whereJsonContains('settings->searchable', true);
    }

    /** @return CustomAttributeQueryBuilder<TModelClass> */
    public function active(): self
    {
        return $this->where('active', true);
    }

    /**
     * Loads what relationshipDefinition() reads, so a list of fields answers it with no query per field.
     *
     * @return CustomAttributeQueryBuilder<TModelClass>
     */
    public function withRelationshipDefinition(): self
    {
        return $this->afterQuery(function (mixed $fields): void {
            if (! $fields instanceof Collection) {
                return;
            }

            $fields
                ->filter(fn (Model $field): bool => $field instanceof CustomAttribute && $field->requiresRelationship())
                ->load(['fromEndDefinition', 'toEndDefinition']);
        });
    }

    /** @return CustomAttributeQueryBuilder<TModelClass> */
    public function withDeactivated(bool $withDeactivated = true): self
    {
        if (! $withDeactivated) {
            return $this;
        }

        return $this->withoutGlobalScope(ActivableScope::class);
    }
}

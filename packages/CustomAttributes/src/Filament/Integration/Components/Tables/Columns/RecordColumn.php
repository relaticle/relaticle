<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Columns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Relaticle\CustomAttributes\Facades\Entities;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractTableColumn;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Tables\ConfiguresColumnLabel;
use Relaticle\CustomAttributes\Models\CustomField;
use Relaticle\CustomAttributes\Models\CustomFieldRelationship;
use Relaticle\CustomAttributes\QueryBuilders\RecordLinkQuery;
use Relaticle\CustomAttributes\Services\Relationships\MissingRelationshipDefinitions;

final class RecordColumn extends AbstractTableColumn
{
    use ConfiguresColumnLabel;

    public function make(CustomField $customField, ?Model $record = null): RecordColumnView
    {
        $column = RecordColumnView::make($customField->getFieldName())
            ->customField($customField)
            ->width('200px')
            ->disabledClick()
            ->extraCellAttributes([
                'style' => 'min-width: 200px; max-width: 200px; overflow: hidden;',
            ]);

        $this->configureLabel($column, $customField);

        $definition = $customField->relationshipDefinition();

        // A column that cannot say where the field points takes itself out of the table
        // rather than the table out of the page.
        if (! $definition instanceof CustomFieldRelationship) {
            resolve(MissingRelationshipDefinitions::class)->report($customField);

            return $column->hidden();
        }

        $this->configureSorting($column, $customField, $definition);
        $this->configureSearching($column, $customField, $definition);

        return $column;
    }

    /**
     * Sorting joins the target's primary attribute, so an entity the host has not registered
     * leaves the column unsorted rather than ordering by nothing.
     */
    private function configureSorting(RecordColumnView $column, CustomField $customField, CustomFieldRelationship $definition): void
    {
        $attribute = $this->primaryAttribute($definition->farEnd($customField)->entityType);

        $column->sortable(
            condition: $attribute !== null,
            query: function (Builder $query, string $direction) use ($customField, $attribute): Builder {
                if ($attribute === null) {
                    return $query;
                }

                return resolve(RecordLinkQuery::class)->orderByLinkedAttribute(
                    $query,
                    $customField,
                    $attribute,
                    $direction,
                );
            },
        );
    }

    private function configureSearching(RecordColumnView $column, CustomField $customField, CustomFieldRelationship $definition): void
    {
        $column->searchable(
            condition: $customField->settings->searchable,
            query: fn (Builder $query, string $search): Builder => resolve(RecordLinkQuery::class)->whereLinkedMatching(
                $query,
                $customField,
                $this->searchAttributes($definition->farEnd($customField)->entityType),
                $search,
            ),
        );
    }

    private function primaryAttribute(string $entityType): ?string
    {
        return Entities::getEntity($entityType)?->getPrimaryAttribute();
    }

    /**
     * @return array<int, string>
     */
    private function searchAttributes(string $entityType): array
    {
        $entity = Entities::getEntity($entityType);

        if ($entity === null) {
            return [];
        }

        $attributes = $entity->getSearchAttributes();

        return $attributes === [] ? [$entity->getPrimaryAttribute()] : $attributes;
    }
}

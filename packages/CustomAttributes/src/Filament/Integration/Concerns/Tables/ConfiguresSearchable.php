<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Concerns\Tables;

use Filament\Tables\Columns\Column;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Relaticle\CustomAttributes\Models\CustomAttribute;

trait ConfiguresSearchable
{
    protected function configureSearchable(Column $column, CustomAttribute $customAttribute): Column
    {
        return $column->searchable(
            condition: $customAttribute->settings->searchable,
            query: function (Builder $query, string $search) use ($customAttribute): Builder {
                $entity = $query->getModel();

                /** @var Builder<Model> */
                return $query->whereHas('customAttributeValues', function (Builder $values) use ($customAttribute, $search, $entity): void {
                    $values->where('custom_attribute_values.custom_attribute_id', $customAttribute->id)
                        ->where($customAttribute->getValueColumn(), 'like', sprintf('%%%s%%', $search))
                        ->whereColumn('custom_attribute_values.entity_id', $entity->qualifyColumn($entity->getKeyName()));
                });
            },
        );
    }
}

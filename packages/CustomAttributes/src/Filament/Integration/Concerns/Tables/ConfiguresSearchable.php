<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Concerns\Tables;

use Filament\Tables\Columns\Column;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Relaticle\CustomAttributes\Models\CustomField;

trait ConfiguresSearchable
{
    protected function configureSearchable(Column $column, CustomField $customField): Column
    {
        return $column->searchable(
            condition: $customField->settings->searchable,
            query: function (Builder $query, string $search) use ($customField): Builder {
                $entity = $query->getModel();

                /** @var Builder<Model> */
                return $query->whereHas('customFieldValues', function (Builder $values) use ($customField, $search, $entity): void {
                    $values->where('custom_field_values.custom_field_id', $customField->id)
                        ->where($customField->getValueColumn(), 'like', sprintf('%%%s%%', $search))
                        ->whereColumn('custom_field_values.entity_id', $entity->qualifyColumn($entity->getKeyName()));
                });
            },
        );
    }
}

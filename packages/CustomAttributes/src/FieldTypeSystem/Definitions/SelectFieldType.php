<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\FieldTypeSystem\Definitions;

use Relaticle\CustomAttributes\FieldTypeSystem\BaseFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldSchema;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\SelectComponent;
use Relaticle\CustomAttributes\Filament\Integration\Components\Infolists\SingleChoiceEntry;
use Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Columns\SingleChoiceColumn;
use Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Filters\SelectFilter;

final class SelectFieldType extends BaseFieldType
{
    public function configure(): FieldSchema
    {
        return FieldSchema::singleChoice()
            ->key('select')
            ->label(__('custom-fields::custom-fields.field_types.select'))
            ->icon('mdi-form-select')
            ->formComponent(SelectComponent::class)
            ->tableColumn(SingleChoiceColumn::class)
            ->tableFilter(SelectFilter::class)
            ->infolistEntry(SingleChoiceEntry::class)
            ->encryptable()
            ->priority(50)
            ->filterable();
    }
}

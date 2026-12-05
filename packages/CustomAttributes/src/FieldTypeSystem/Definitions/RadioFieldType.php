<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\FieldTypeSystem\Definitions;

use Relaticle\CustomAttributes\FieldTypeSystem\BaseFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldSchema;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\RadioComponent;
use Relaticle\CustomAttributes\Filament\Integration\Components\Infolists\SingleChoiceEntry;
use Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Columns\SingleChoiceColumn;
use Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Filters\SelectFilter;

/**
 * ABOUTME: Field type definition for Radio fields
 * ABOUTME: Provides Radio functionality with appropriate validation rules
 */
final class RadioFieldType extends BaseFieldType
{
    public function configure(): FieldSchema
    {
        return FieldSchema::singleChoice()
            ->key('radio')
            ->label(__('custom-fields::custom-fields.field_types.radio'))
            ->icon('mdi-radiobox-marked')
            ->formComponent(RadioComponent::class)
            ->tableColumn(SingleChoiceColumn::class)
            ->tableFilter(SelectFilter::class)
            ->infolistEntry(SingleChoiceEntry::class)
            ->priority(45)
            ->filterable();
    }
}

<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\FieldTypeSystem\Definitions;

use Relaticle\CustomAttributes\FieldTypeSystem\BaseFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldSchema;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\RadioComponent;
use Relaticle\CustomAttributes\Filament\Integration\Components\Infolists\SingleChoiceEntry;
use Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Columns\SingleChoiceColumn;

final class RadioFieldType extends BaseFieldType
{
    public function configure(): FieldSchema
    {
        return FieldSchema::singleChoice()
            ->key('radio')
            ->label(__('custom-attributes::custom-attributes.field_types.radio'))
            ->icon('lucide-circle-dot')
            ->formComponent(RadioComponent::class)
            ->tableColumn(SingleChoiceColumn::class)
            ->infolistEntry(SingleChoiceEntry::class)
            ->priority(45);
    }
}

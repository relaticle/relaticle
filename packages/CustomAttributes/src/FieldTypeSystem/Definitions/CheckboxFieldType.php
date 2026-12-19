<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\FieldTypeSystem\Definitions;

use Relaticle\CustomAttributes\FieldTypeSystem\BaseFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldSchema;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\CheckboxComponent;
use Relaticle\CustomAttributes\Filament\Integration\Components\Infolists\BooleanEntry;
use Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Columns\IconColumn;

final class CheckboxFieldType extends BaseFieldType
{
    public function configure(): FieldSchema
    {
        return FieldSchema::boolean()
            ->key('checkbox')
            ->label(__('custom-attributes::custom-attributes.field_types.checkbox'))
            ->icon('lucide-circle-check')
            ->formComponent(CheckboxComponent::class)
            ->tableColumn(IconColumn::class)
            ->infolistEntry(BooleanEntry::class)
            ->priority(50);
    }
}

<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\FieldTypeSystem\Definitions;

use Relaticle\CustomAttributes\FieldTypeSystem\BaseFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldSchema;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\ToggleComponent;
use Relaticle\CustomAttributes\Filament\Integration\Components\Infolists\BooleanEntry;
use Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Columns\IconColumn;

final class ToggleFieldType extends BaseFieldType
{
    public function configure(): FieldSchema
    {
        return FieldSchema::boolean()
            ->key('toggle')
            ->label(__('custom-attributes::custom-attributes.field_types.toggle'))
            ->icon('lucide-sliders-horizontal')
            ->formComponent(ToggleComponent::class)
            ->tableColumn(IconColumn::class)
            ->infolistEntry(BooleanEntry::class)
            ->priority(52);
    }
}

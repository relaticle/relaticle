<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\FieldTypeSystem\Definitions;

use Relaticle\CustomAttributes\FieldTypeSystem\BaseFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldSchema;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\ToggleButtonsComponent;
use Relaticle\CustomAttributes\Filament\Integration\Components\Infolists\SingleChoiceEntry;
use Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Columns\SingleChoiceColumn;

final class ToggleButtonsFieldType extends BaseFieldType
{
    public function configure(): FieldSchema
    {
        return FieldSchema::singleChoice()
            ->key('toggle-buttons')
            ->label(__('custom-attributes::custom-attributes.field_types.toggle_buttons'))
            ->icon('lucide-columns-3')
            ->formComponent(ToggleButtonsComponent::class)
            ->tableColumn(SingleChoiceColumn::class)
            ->infolistEntry(SingleChoiceEntry::class)
            ->priority(53);
    }
}

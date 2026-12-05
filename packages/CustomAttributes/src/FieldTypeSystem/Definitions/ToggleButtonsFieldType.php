<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\FieldTypeSystem\Definitions;

use Relaticle\CustomAttributes\FieldTypeSystem\BaseFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldSchema;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\ToggleButtonsComponent;
use Relaticle\CustomAttributes\Filament\Integration\Components\Infolists\SingleChoiceEntry;
use Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Columns\SingleChoiceColumn;
use Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Filters\SelectFilter;

/**
 * ABOUTME: Field type definition for Toggle Buttons fields
 * ABOUTME: Provides Toggle Buttons functionality with appropriate validation rules
 */
final class ToggleButtonsFieldType extends BaseFieldType
{
    public function configure(): FieldSchema
    {
        return FieldSchema::singleChoice()
            ->key('toggle-buttons')
            ->label(__('custom-fields::custom-fields.field_types.toggle_buttons'))
            ->icon('mdi-toggle-switch-off-outline')
            ->formComponent(ToggleButtonsComponent::class)
            ->tableColumn(SingleChoiceColumn::class)
            ->tableFilter(SelectFilter::class)
            ->infolistEntry(SingleChoiceEntry::class)
            ->priority(53)
            ->filterable();
    }
}

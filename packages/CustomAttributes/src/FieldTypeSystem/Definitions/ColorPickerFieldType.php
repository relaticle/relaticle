<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\FieldTypeSystem\Definitions;

use Relaticle\CustomAttributes\FieldTypeSystem\BaseFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldSchema;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\ColorPickerComponent;
use Relaticle\CustomAttributes\Filament\Integration\Components\Infolists\ColorEntry;
use Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Columns\ColorColumn;

/**
 * ABOUTME: Field type definition for Color Picker fields
 * ABOUTME: Provides Color Picker functionality with appropriate validation rules
 */
final class ColorPickerFieldType extends BaseFieldType
{
    public function configure(): FieldSchema
    {
        return FieldSchema::text()
            ->key('color-picker')
            ->label(__('custom-fields::custom-fields.field_types.color_picker'))
            ->icon('lucide-swatch-book')
            ->formComponent(ColorPickerComponent::class)
            ->tableColumn(ColorColumn::class)
            ->infolistEntry(ColorEntry::class)
            ->priority(90)
            ->defaultValidationRules([
                'regex:/^#([0-9a-fA-F]{6}|[0-9a-fA-F]{3})$/',
            ]);
    }
}

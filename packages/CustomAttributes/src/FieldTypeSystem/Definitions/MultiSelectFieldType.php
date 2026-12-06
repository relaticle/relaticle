<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\FieldTypeSystem\Definitions;

use Relaticle\CustomAttributes\FieldTypeSystem\BaseFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldSchema;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\MultiSelectComponent;
use Relaticle\CustomAttributes\Filament\Integration\Components\Infolists\MultiChoiceEntry;
use Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Columns\MultiChoiceColumn;

/**
 * ABOUTME: Field type definition for Multi Select fields
 * ABOUTME: Provides Multi Select functionality with appropriate validation rules
 */
final class MultiSelectFieldType extends BaseFieldType
{
    public function configure(): FieldSchema
    {
        return FieldSchema::multiChoice()
            ->key('multi-select')
            ->label(__('custom-fields::custom-fields.field_types.multi_select'))
            ->icon('lucide-list-ordered')
            ->formComponent(MultiSelectComponent::class)
            ->tableColumn(MultiChoiceColumn::class)
            ->infolistEntry(MultiChoiceEntry::class)
            ->supportsOptionColors()
            ->priority(42);
    }
}

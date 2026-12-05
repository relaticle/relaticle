<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\FieldTypeSystem\Definitions;

use Relaticle\CustomAttributes\FieldTypeSystem\BaseFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldSchema;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\CheckboxListComponent;
use Relaticle\CustomAttributes\Filament\Integration\Components\Infolists\MultiChoiceEntry;
use Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Columns\MultiChoiceColumn;
use Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Filters\SelectFilter;
use Relaticle\CustomAttributes\Validation\Capabilities\MaxSelectionsCapability;
use Relaticle\CustomAttributes\Validation\Capabilities\MinSelectionsCapability;

/**
 * ABOUTME: Field type definition for Checkbox List fields
 * ABOUTME: Provides Checkbox List functionality with appropriate validation rules
 */
final class CheckboxListFieldType extends BaseFieldType
{
    public function configure(): FieldSchema
    {
        return FieldSchema::multiChoice()
            ->key('checkbox-list')
            ->label(__('custom-fields::custom-fields.field_types.checkbox_list'))
            ->icon('mdi-checkbox-multiple-marked')
            ->formComponent(CheckboxListComponent::class)
            ->tableColumn(MultiChoiceColumn::class)
            ->tableFilter(SelectFilter::class)
            ->infolistEntry(MultiChoiceEntry::class)
            ->priority(55)
            ->withValidationCapabilities(
                MinSelectionsCapability::class,
                MaxSelectionsCapability::class,
            )
            ->filterable();
    }
}

<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\FieldTypeSystem\Definitions;

use Relaticle\CustomAttributes\FieldTypeSystem\BaseFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldSchema;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\TagsInputComponent;
use Relaticle\CustomAttributes\Filament\Integration\Components\Infolists\MultiChoiceEntry;
use Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Columns\MultiChoiceColumn;
use Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Filters\TagsFilter;
use Relaticle\CustomAttributes\Validation\Capabilities\MaxSelectionsCapability;
use Relaticle\CustomAttributes\Validation\Capabilities\MinSelectionsCapability;

/**
 * ABOUTME: Field type definition for Tags Input fields
 * ABOUTME: Provides Tags Input functionality with appropriate validation rules
 */
final class TagsInputFieldType extends BaseFieldType
{
    public function configure(): FieldSchema
    {
        return FieldSchema::multiChoice()
            ->key('tags-input')
            ->label(__('custom-fields::custom-fields.field_types.tags_input'))
            ->icon('mdi-tag-multiple')
            ->formComponent(TagsInputComponent::class)
            ->tableColumn(MultiChoiceColumn::class)
            ->tableFilter(TagsFilter::class)
            ->filterable()
            ->searchable(false)
            ->infolistEntry(MultiChoiceEntry::class)
            ->priority(70)
            ->withValidationCapabilities(
                MinSelectionsCapability::class,
                MaxSelectionsCapability::class,
            )
            ->withArbitraryValues()
            ->importExample('tag1, tag2, tag3');
    }
}

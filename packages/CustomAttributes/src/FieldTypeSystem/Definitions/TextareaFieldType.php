<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\FieldTypeSystem\Definitions;

use Relaticle\CustomAttributes\FieldTypeSystem\BaseFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldSchema;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\TextareaFormComponent;
use Relaticle\CustomAttributes\Filament\Integration\Components\Infolists\TextEntry;
use Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Columns\TextColumn;
use Relaticle\CustomAttributes\Validation\Capabilities\MaxLengthCapability;
use Relaticle\CustomAttributes\Validation\Capabilities\MinLengthCapability;

/**
 * ABOUTME: Field type definition for Textarea fields
 * ABOUTME: Provides Textarea functionality with appropriate validation rules
 */
final class TextareaFieldType extends BaseFieldType
{
    public function configure(): FieldSchema
    {
        return FieldSchema::text()
            ->key('textarea')
            ->label(__('custom-fields::custom-fields.field_types.textarea'))
            ->icon('mdi-form-textarea')
            ->formComponent(TextareaFormComponent::class)
            ->tableColumn(TextColumn::class)
            ->infolistEntry(TextEntry::class)
            ->supportsUniqueConstraint()
            ->priority(15)
            ->withValidationCapabilities(
                MinLengthCapability::class,
                MaxLengthCapability::class,
            );
    }
}

<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\FieldTypeSystem\Definitions;

use Relaticle\CustomAttributes\FieldTypeSystem\BaseFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldSchema;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\TextInputComponent;
use Relaticle\CustomAttributes\Filament\Integration\Components\Infolists\TextEntry;
use Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Columns\TextColumn;
use Relaticle\CustomAttributes\Validation\Capabilities\MaxLengthCapability;
use Relaticle\CustomAttributes\Validation\Capabilities\MinLengthCapability;

/**
 * ABOUTME: Field type definition for standard text input fields
 * ABOUTME: Provides text input functionality with validation rules like min/max length
 */
final class TextFieldType extends BaseFieldType
{
    public function configure(): FieldSchema
    {
        return FieldSchema::text()
            ->key('text')
            ->label(__('custom-fields::custom-fields.field_types.text'))
            ->icon('mdi-form-textbox')
            ->formComponent(TextInputComponent::class)
            ->tableColumn(TextColumn::class)
            ->infolistEntry(TextEntry::class)
            ->encryptable()
            ->supportsUniqueConstraint()
            ->priority(10)
            ->withValidationCapabilities(
                MinLengthCapability::class,
                MaxLengthCapability::class,
            );
    }
}

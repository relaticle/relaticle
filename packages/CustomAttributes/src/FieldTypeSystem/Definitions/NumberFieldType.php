<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\FieldTypeSystem\Definitions;

use Relaticle\CustomAttributes\FieldTypeSystem\BaseFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldSchema;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\NumberComponent;
use Relaticle\CustomAttributes\Filament\Integration\Components\Infolists\TextEntry;
use Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Columns\TextColumn;
use Relaticle\CustomAttributes\Validation\Capabilities\DecimalPlacesCapability;
use Relaticle\CustomAttributes\Validation\Capabilities\MaxValueCapability;
use Relaticle\CustomAttributes\Validation\Capabilities\MinValueCapability;

/**
 * ABOUTME: Field type definition for numeric input fields
 * ABOUTME: Provides number input functionality with validation for min/max values
 */
final class NumberFieldType extends BaseFieldType
{
    public function configure(): FieldSchema
    {
        return FieldSchema::numeric()
            ->key('number')
            ->label(__('custom-fields::custom-fields.field_types.number'))
            ->icon('mdi-numeric')
            ->formComponent(NumberComponent::class)
            ->tableColumn(TextColumn::class)
            ->infolistEntry(TextEntry::class)
            ->supportsUniqueConstraint()
            ->priority(20)
            ->withValidationCapabilities(
                MinValueCapability::class,
                MaxValueCapability::class,
                DecimalPlacesCapability::class,
            );
    }
}

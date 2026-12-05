<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\FieldTypeSystem\Definitions;

use Relaticle\CustomAttributes\FieldTypeSystem\BaseFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldSchema;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\DateComponent;
use Relaticle\CustomAttributes\Filament\Integration\Components\Infolists\DateTimeEntry;
use Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Columns\DateTimeColumn;
use Relaticle\CustomAttributes\Validation\Capabilities\MaxDateCapability;
use Relaticle\CustomAttributes\Validation\Capabilities\MinDateCapability;

/**
 * ABOUTME: Field type definition for Date fields
 * ABOUTME: Provides Date functionality with appropriate validation rules
 */
class DateFieldType extends BaseFieldType
{
    public function configure(): FieldSchema
    {
        return FieldSchema::date()
            ->key('date')
            ->label(__('custom-fields::custom-fields.field_types.date'))
            ->icon('mdi-calendar')
            ->formComponent(DateComponent::class)
            ->tableColumn(DateTimeColumn::class)
            ->infolistEntry(DateTimeEntry::class)
            ->priority(30)
            ->withValidationCapabilities(
                MinDateCapability::class,
                MaxDateCapability::class,
            );
    }
}

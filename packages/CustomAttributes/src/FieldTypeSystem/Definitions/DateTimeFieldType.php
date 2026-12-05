<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\FieldTypeSystem\Definitions;

use Relaticle\CustomAttributes\FieldTypeSystem\BaseFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldSchema;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\DateTimeComponent;
use Relaticle\CustomAttributes\Filament\Integration\Components\Infolists\DateTimeEntry;
use Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Columns\DateTimeColumn;
use Relaticle\CustomAttributes\Validation\Capabilities\MaxDateCapability;
use Relaticle\CustomAttributes\Validation\Capabilities\MinDateCapability;

class DateTimeFieldType extends BaseFieldType
{
    public function configure(): FieldSchema
    {
        return FieldSchema::dateTime()
            ->key('date-time')
            ->label(__('custom-fields::custom-fields.field_types.date_time'))
            ->icon('mdi-calendar-clock')
            ->formComponent(DateTimeComponent::class)
            ->tableColumn(DateTimeColumn::class)
            ->infolistEntry(DateTimeEntry::class)
            ->priority(35)
            ->withValidationCapabilities(
                MinDateCapability::class,
                MaxDateCapability::class,
            );
    }
}

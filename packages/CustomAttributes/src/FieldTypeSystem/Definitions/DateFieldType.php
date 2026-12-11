<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\FieldTypeSystem\Definitions;

use Relaticle\CustomAttributes\FieldTypeSystem\BaseFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldSchema;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\DateComponent;
use Relaticle\CustomAttributes\Filament\Integration\Components\Infolists\DateTimeEntry;
use Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Columns\DateTimeColumn;

class DateFieldType extends BaseFieldType
{
    public function configure(): FieldSchema
    {
        return FieldSchema::date()
            ->key('date')
            ->label(__('custom-attributes::custom-attributes.field_types.date'))
            ->icon('lucide-calendar')
            ->formComponent(DateComponent::class)
            ->tableColumn(DateTimeColumn::class)
            ->infolistEntry(DateTimeEntry::class)
            ->priority(30);
    }
}

<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\FieldTypeSystem\Definitions;

use Relaticle\CustomAttributes\FieldTypeSystem\BaseFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldSchema;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\RecordSelectComponent;
use Relaticle\CustomAttributes\Filament\Integration\Components\Infolists\RecordEntry;
use Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Columns\RecordColumn;
use Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Filters\RecordFilter;

final class RecordFieldType extends BaseFieldType
{
    public function configure(): FieldSchema
    {
        return FieldSchema::multiChoice()
            ->key('record')
            ->label(__('custom-fields::custom-fields.field_types.record'))
            ->icon('heroicon-o-link')
            ->formComponent(RecordSelectComponent::class)
            ->tableColumn(RecordColumn::class)
            ->tableFilter(RecordFilter::class)
            ->infolistEntry(RecordEntry::class)
            ->withoutUserOptions()
            ->requiresLookupType()
            ->supportsMultiValue()
            ->sortable(false)
            ->searchable(false)
            ->filterable()
            ->priority(45)
            ->importExample('01JJXYZ123ABC456DEF789GHI');
    }
}

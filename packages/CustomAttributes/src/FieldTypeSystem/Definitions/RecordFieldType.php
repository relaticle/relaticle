<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\FieldTypeSystem\Definitions;

use Relaticle\CustomAttributes\FieldTypeSystem\BaseFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldSchema;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\RecordSelectComponent;
use Relaticle\CustomAttributes\Filament\Integration\Components\Infolists\RecordEntry;
use Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Columns\RecordColumn;

final class RecordFieldType extends BaseFieldType
{
    public const string KEY = 'record';

    public function configure(): FieldSchema
    {
        return FieldSchema::multiChoice()
            ->key(self::KEY)
            ->label(__('custom-attributes::custom-attributes.field_types.record'))
            ->icon('lucide-link')
            ->formComponent(RecordSelectComponent::class)
            ->tableColumn(RecordColumn::class)
            ->infolistEntry(RecordEntry::class)
            ->withoutUserOptions()
            ->requiresRelationship()
            ->sortable(false)
            ->searchable(false)
            ->priority(45);
    }
}

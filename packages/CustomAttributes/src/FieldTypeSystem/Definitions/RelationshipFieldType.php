<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\FieldTypeSystem\Definitions;

use Relaticle\CustomAttributes\FieldTypeSystem\BaseFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldSchema;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\RelationshipSelectComponent;
use Relaticle\CustomAttributes\Filament\Integration\Components\Infolists\RecordEntry;
use Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Columns\RecordColumn;

final class RelationshipFieldType extends BaseFieldType
{
    public const string KEY = 'relationship';

    public function configure(): FieldSchema
    {
        return FieldSchema::multiChoice()
            ->key(self::KEY)
            ->label(__('custom-attributes::custom-attributes.field_types.relationship'))
            ->icon('lucide-arrow-right-left')
            ->formComponent(RelationshipSelectComponent::class)
            ->tableColumn(RecordColumn::class)
            ->infolistEntry(RecordEntry::class)
            ->withoutUserOptions()
            ->requiresRelationship()
            ->supportsPairing()
            ->sortable(false)
            ->searchable(false)
            ->priority(46);
    }
}

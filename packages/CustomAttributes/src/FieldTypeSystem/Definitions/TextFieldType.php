<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\FieldTypeSystem\Definitions;

use Relaticle\CustomAttributes\FieldTypeSystem\BaseFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldSchema;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\TextInputComponent;
use Relaticle\CustomAttributes\Filament\Integration\Components\Infolists\TextEntry;
use Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Columns\TextColumn;

final class TextFieldType extends BaseFieldType
{
    public function configure(): FieldSchema
    {
        return FieldSchema::text()
            ->key('text')
            ->label(__('custom-attributes::custom-attributes.field_types.text'))
            ->icon('lucide-text-align-start')
            ->formComponent(TextInputComponent::class)
            ->tableColumn(TextColumn::class)
            ->infolistEntry(TextEntry::class)
            ->supportsUniqueConstraint()
            ->priority(10);
    }
}

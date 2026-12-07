<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\FieldTypeSystem\Definitions;

use Relaticle\CustomAttributes\FieldTypeSystem\BaseFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldSchema;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\TagsInputComponent;
use Relaticle\CustomAttributes\Filament\Integration\Components\Infolists\MultiChoiceEntry;
use Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Columns\MultiChoiceColumn;

final class TagsInputFieldType extends BaseFieldType
{
    public function configure(): FieldSchema
    {
        return FieldSchema::multiChoice()
            ->key('tags-input')
            ->label(__('custom-attributes::custom-attributes.field_types.tags_input'))
            ->icon('lucide-tag')
            ->formComponent(TagsInputComponent::class)
            ->tableColumn(MultiChoiceColumn::class)
            ->searchable(false)
            ->infolistEntry(MultiChoiceEntry::class)
            ->supportsOptionColors()
            ->priority(70)
            ->withArbitraryValues();
    }
}

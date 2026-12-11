<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\FieldTypeSystem\Definitions;

use Relaticle\CustomAttributes\FieldTypeSystem\BaseFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldSchema;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\SelectComponent;
use Relaticle\CustomAttributes\Filament\Integration\Components\Infolists\SingleChoiceEntry;
use Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Columns\SingleChoiceColumn;

final class StatusFieldType extends BaseFieldType
{
    public const string KEY = 'status';

    public function configure(): FieldSchema
    {
        return FieldSchema::singleChoice()
            ->key(self::KEY)
            ->label(__('custom-attributes::custom-attributes.field_types.status'))
            ->icon('lucide-circle-check-big')
            ->formComponent(SelectComponent::class)
            ->tableColumn(SingleChoiceColumn::class)
            ->infolistEntry(SingleChoiceEntry::class)
            ->supportsOptionColors()
            ->carriesOptionCategories()
            ->priority(51);
    }
}

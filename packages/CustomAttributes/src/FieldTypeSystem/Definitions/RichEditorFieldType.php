<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\FieldTypeSystem\Definitions;

use Relaticle\CustomAttributes\FieldTypeSystem\BaseFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldSchema;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\RichEditorComponent;
use Relaticle\CustomAttributes\Filament\Integration\Components\Infolists\HtmlEntry;
use Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Columns\RichTextColumn;

final class RichEditorFieldType extends BaseFieldType
{
    public function configure(): FieldSchema
    {
        return FieldSchema::text()
            ->key('rich-editor')
            ->label(__('custom-attributes::custom-attributes.field_types.rich_editor'))
            ->icon('lucide-square-pen')
            ->formComponent(RichEditorComponent::class)
            ->tableColumn(RichTextColumn::class)
            ->infolistEntry(HtmlEntry::class)
            ->priority(80);
    }
}

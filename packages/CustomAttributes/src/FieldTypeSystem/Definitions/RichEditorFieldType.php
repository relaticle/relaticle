<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\FieldTypeSystem\Definitions;

use Relaticle\CustomAttributes\FieldTypeSystem\BaseFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldSchema;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\RichEditorComponent;
use Relaticle\CustomAttributes\Filament\Integration\Components\Infolists\HtmlEntry;
use Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Columns\RichTextColumn;

/**
 * ABOUTME: Field type definition for Rich Editor fields
 * ABOUTME: Provides Rich Editor functionality with appropriate validation rules
 */
final class RichEditorFieldType extends BaseFieldType
{
    public function configure(): FieldSchema
    {
        return FieldSchema::text()
            ->key('rich-editor')
            ->label(__('custom-fields::custom-fields.field_types.rich_editor'))
            ->icon('lucide-square-pen')
            ->formComponent(RichEditorComponent::class)
            ->tableColumn(RichTextColumn::class)
            ->infolistEntry(HtmlEntry::class)
            ->priority(80);
    }
}

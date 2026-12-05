<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\FieldTypeSystem\Definitions;

use Relaticle\CustomAttributes\FieldTypeSystem\BaseFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldSchema;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\EmailComponent;
use Relaticle\CustomAttributes\Filament\Integration\Components\Infolists\EmailEntry;
use Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Columns\EmailColumn;

/**
 * ABOUTME: Field type definition for email input fields
 * ABOUTME: Provides specialized email input with enhanced validation and formatting
 */
final class EmailFieldType extends BaseFieldType
{
    public function configure(): FieldSchema
    {
        return FieldSchema::multiChoice()
            ->key('email')
            ->label(__('custom-fields::custom-fields.field_types.email'))
            ->icon('heroicon-o-envelope')
            ->formComponent(EmailComponent::class)
            ->tableColumn(EmailColumn::class)
            ->infolistEntry(EmailEntry::class)
            ->priority(15)
            ->searchable()
            ->sortable()
            ->supportsMultiValue()
            ->supportsUniqueConstraint()
            ->withArbitraryValues()
            ->withoutUserOptions()
            ->defaultItemValidationRules(['email', 'max:254']);
    }
}

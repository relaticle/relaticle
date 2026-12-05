<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\FieldTypeSystem\Definitions;

use Relaticle\CustomAttributes\FieldTypeSystem\BaseFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldSchema;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\PhoneComponent;
use Relaticle\CustomAttributes\Filament\Integration\Components\Infolists\PhoneEntry;
use Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Columns\PhoneColumn;
use Relaticle\CustomAttributes\Services\Phone\CountryPhoneService;

/**
 * ABOUTME: Field type definition for phone number input fields
 * ABOUTME: Provides specialized phone input with country selector and E.164 formatting
 * ABOUTME: Supports multiple phone numbers like email field
 */
final class PhoneFieldType extends BaseFieldType
{
    public function configure(): FieldSchema
    {
        return FieldSchema::multiChoice()
            ->key('phone')
            ->label(__('custom-fields::custom-fields.field_types.phone'))
            ->icon('heroicon-o-phone')
            ->formComponent(PhoneComponent::class)
            ->tableColumn(PhoneColumn::class)
            ->infolistEntry(PhoneEntry::class)
            ->priority(16)
            ->encryptable()
            ->searchable()
            ->sortable()
            ->supportsMultiValue()
            ->supportsUniqueConstraint()
            ->withArbitraryValues()
            ->withoutUserOptions()
            ->defaultItemValidationRules(['phone:AUTO']);
    }

    public function setValue(string $value): string
    {
        return resolve(CountryPhoneService::class)->normalize($value);
    }
}

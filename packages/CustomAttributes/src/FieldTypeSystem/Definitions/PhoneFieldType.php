<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\FieldTypeSystem\Definitions;

use Relaticle\CustomAttributes\FieldTypeSystem\BaseFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldSchema;
use Relaticle\CustomAttributes\Services\Phone\CountryPhoneService;

final class PhoneFieldType extends BaseFieldType
{
    public function configure(): FieldSchema
    {
        return FieldSchema::multiChoice()
            ->key('phone')
            ->label(__('custom-attributes::custom-attributes.field_types.phone'))
            ->icon('lucide-phone')
            ->priority(16)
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

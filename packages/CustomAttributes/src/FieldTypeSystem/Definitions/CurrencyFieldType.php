<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\FieldTypeSystem\Definitions;

use Relaticle\CustomAttributes\Data\Settings\CurrencyFieldSettingsData;
use Relaticle\CustomAttributes\FieldTypeSystem\BaseFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldSchema;

final class CurrencyFieldType extends BaseFieldType
{
    public function configure(): FieldSchema
    {
        return FieldSchema::float()
            ->key('currency')
            ->label(__('custom-attributes::custom-attributes.field_types.currency'))
            ->icon('lucide-banknote')
            ->priority(25)
            ->withSettings(CurrencyFieldSettingsData::class)
            ->exportTransformer(function (mixed $value): ?string {
                if ($value === null) {
                    return null;
                }

                return rtrim(rtrim(number_format((float) $value, 10, '.', ''), '0'), '.');
            });
    }
}

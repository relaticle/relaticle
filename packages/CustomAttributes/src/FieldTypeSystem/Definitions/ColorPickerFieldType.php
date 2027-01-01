<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\FieldTypeSystem\Definitions;

use Relaticle\CustomAttributes\FieldTypeSystem\BaseFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldSchema;

final class ColorPickerFieldType extends BaseFieldType
{
    public function configure(): FieldSchema
    {
        return FieldSchema::text()
            ->key('color-picker')
            ->label(__('custom-attributes::custom-attributes.field_types.color_picker'))
            ->icon('lucide-swatch-book')
            ->priority(90)
            ->defaultValidationRules([
                'regex:/^#([0-9a-fA-F]{6}|[0-9a-fA-F]{3})$/',
            ]);
    }
}

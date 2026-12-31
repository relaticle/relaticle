<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\FieldTypeSystem\Definitions;

use Relaticle\CustomAttributes\FieldTypeSystem\BaseFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldSchema;

final class MultiSelectFieldType extends BaseFieldType
{
    public function configure(): FieldSchema
    {
        return FieldSchema::multiChoice()
            ->key('multi-select')
            ->label(__('custom-attributes::custom-attributes.field_types.multi_select'))
            ->icon('lucide-list-ordered')
            ->supportsOptionColors()
            ->priority(42);
    }
}

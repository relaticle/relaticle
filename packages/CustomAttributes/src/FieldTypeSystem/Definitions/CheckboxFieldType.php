<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\FieldTypeSystem\Definitions;

use Relaticle\CustomAttributes\FieldTypeSystem\BaseFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldSchema;

final class CheckboxFieldType extends BaseFieldType
{
    public function configure(): FieldSchema
    {
        return FieldSchema::boolean()
            ->key('checkbox')
            ->label(__('custom-attributes::custom-attributes.field_types.checkbox'))
            ->icon('lucide-circle-check')
            ->priority(50);
    }
}

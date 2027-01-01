<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\FieldTypeSystem\Definitions;

use Relaticle\CustomAttributes\FieldTypeSystem\BaseFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldSchema;

final class RadioFieldType extends BaseFieldType
{
    public function configure(): FieldSchema
    {
        return FieldSchema::singleChoice()
            ->key('radio')
            ->label(__('custom-attributes::custom-attributes.field_types.radio'))
            ->icon('lucide-circle-dot')
            ->priority(45);
    }
}

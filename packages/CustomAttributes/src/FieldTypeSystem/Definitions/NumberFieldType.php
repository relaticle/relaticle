<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\FieldTypeSystem\Definitions;

use Relaticle\CustomAttributes\FieldTypeSystem\BaseFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldSchema;

final class NumberFieldType extends BaseFieldType
{
    public function configure(): FieldSchema
    {
        return FieldSchema::numeric()
            ->key('number')
            ->label(__('custom-attributes::custom-attributes.field_types.number'))
            ->icon('lucide-hash')
            ->supportsUniqueConstraint()
            ->priority(20);
    }
}

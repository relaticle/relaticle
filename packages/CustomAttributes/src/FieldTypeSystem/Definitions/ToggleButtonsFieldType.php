<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\FieldTypeSystem\Definitions;

use Relaticle\CustomAttributes\FieldTypeSystem\BaseFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldSchema;

final class ToggleButtonsFieldType extends BaseFieldType
{
    public function configure(): FieldSchema
    {
        return FieldSchema::singleChoice()
            ->key('toggle-buttons')
            ->label(__('custom-attributes::custom-attributes.field_types.toggle_buttons'))
            ->icon('lucide-columns-3')
            ->priority(53);
    }
}

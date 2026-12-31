<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\FieldTypeSystem\Definitions;

use Relaticle\CustomAttributes\FieldTypeSystem\BaseFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldSchema;

final class TagsInputFieldType extends BaseFieldType
{
    public function configure(): FieldSchema
    {
        return FieldSchema::multiChoice()
            ->key('tags-input')
            ->label(__('custom-attributes::custom-attributes.field_types.tags_input'))
            ->icon('lucide-tag')
            ->searchable(false)
            ->supportsOptionColors()
            ->priority(70)
            ->withArbitraryValues();
    }
}

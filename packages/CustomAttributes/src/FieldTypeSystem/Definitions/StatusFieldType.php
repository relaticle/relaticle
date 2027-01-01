<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\FieldTypeSystem\Definitions;

use Relaticle\CustomAttributes\FieldTypeSystem\BaseFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldSchema;

final class StatusFieldType extends BaseFieldType
{
    public const string KEY = 'status';

    public function configure(): FieldSchema
    {
        return FieldSchema::singleChoice()
            ->key(self::KEY)
            ->label(__('custom-attributes::custom-attributes.field_types.status'))
            ->icon('lucide-circle-check-big')
            ->supportsOptionColors()
            ->carriesOptionCategories()
            ->priority(51);
    }
}

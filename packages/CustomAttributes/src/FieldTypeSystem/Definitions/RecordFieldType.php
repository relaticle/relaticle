<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\FieldTypeSystem\Definitions;

use Relaticle\CustomAttributes\FieldTypeSystem\BaseFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldSchema;

final class RecordFieldType extends BaseFieldType
{
    public const string KEY = 'record';

    public function configure(): FieldSchema
    {
        return FieldSchema::multiChoice()
            ->key(self::KEY)
            ->label(__('custom-attributes::custom-attributes.field_types.record'))
            ->icon('lucide-link')
            ->withoutUserOptions()
            ->requiresRelationship()
            ->sortable(false)
            ->searchable(false)
            ->priority(45);
    }
}

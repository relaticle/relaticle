<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\FieldTypeSystem\Definitions;

use Relaticle\CustomAttributes\FieldTypeSystem\BaseFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldSchema;

final class RelationshipFieldType extends BaseFieldType
{
    public const string KEY = 'relationship';

    public function configure(): FieldSchema
    {
        return FieldSchema::multiChoice()
            ->key(self::KEY)
            ->label(__('custom-attributes::custom-attributes.field_types.relationship'))
            ->icon('lucide-arrow-right-left')
            ->withoutUserOptions()
            ->requiresRelationship()
            ->supportsPairing()
            ->sortable(false)
            ->searchable(false)
            ->priority(46);
    }
}

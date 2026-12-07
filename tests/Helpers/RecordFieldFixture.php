<?php

declare(strict_types=1);

namespace Tests\Helpers;

use App\Enums\CustomAttributeType;
use App\Models\CustomAttribute;
use App\Models\Workspace;
use Relaticle\CustomAttributes\Data\FieldSlotData;
use Relaticle\CustomAttributes\Data\RelationshipDefinitionData;
use Relaticle\CustomAttributes\Enums\RelationshipCardinality;
use Relaticle\CustomAttributes\Models\CustomAttributeRelationship;
use Relaticle\CustomAttributes\Services\Relationships\CreateRelationshipDefinition;
use Relaticle\CustomAttributes\Services\TenantContextService;

final class RecordFieldFixture
{
    public static function record(
        Workspace $workspace,
        string $entityType,
        string $targetEntityType,
        string $code,
        RelationshipCardinality $cardinality = RelationshipCardinality::ManyToMany,
        ?string $name = null,
    ): CustomAttribute {
        $field = self::field($workspace, $entityType, $code, $name ?? ucfirst($code), CustomAttributeType::RECORD->value);

        self::definition(new RelationshipDefinitionData(
            code: $entityType.'_'.$code,
            fromEntityType: $entityType,
            toEntityType: $targetEntityType,
            cardinality: $cardinality,
            fromField: new FieldSlotData(name: $field->name, fieldId: $field->getKey()),
        ));

        return $field->refresh();
    }

    /** @return array{0: CustomAttribute, 1: CustomAttribute} */
    public static function paired(
        Workspace $workspace,
        string $entityType,
        string $targetEntityType,
        string $code,
        string $farCode,
        RelationshipCardinality $cardinality = RelationshipCardinality::ManyToMany,
    ): array {
        $near = self::field($workspace, $entityType, $code, ucfirst($code), CustomAttributeType::RELATIONSHIP->value);
        $far = self::field($workspace, $targetEntityType, $farCode, ucfirst($farCode), CustomAttributeType::RELATIONSHIP->value);

        self::definition(new RelationshipDefinitionData(
            code: $entityType.'_'.$code,
            fromEntityType: $entityType,
            toEntityType: $targetEntityType,
            cardinality: $cardinality,
            fromField: new FieldSlotData(name: $near->name, fieldId: $near->getKey()),
            toField: new FieldSlotData(name: $far->name, fieldId: $far->getKey()),
        ));

        return [$near->refresh(), $far->refresh()];
    }

    public static function pointAt(
        CustomAttribute $field,
        string $targetEntityType,
        RelationshipCardinality $cardinality = RelationshipCardinality::ManyToMany,
    ): CustomAttribute {
        TenantContextService::setTenantId($field->tenant_id);

        self::definition(new RelationshipDefinitionData(
            code: $field->entity_type.'_'.$field->code,
            fromEntityType: (string) $field->entity_type,
            toEntityType: $targetEntityType,
            cardinality: $cardinality,
            fromField: new FieldSlotData(name: $field->name, fieldId: $field->getKey()),
        ));

        return $field->refresh();
    }

    private static function definition(RelationshipDefinitionData $data): CustomAttributeRelationship
    {
        return resolve(CreateRelationshipDefinition::class)->execute($data);
    }

    private static function field(Workspace $workspace, string $entityType, string $code, string $name, string $type): CustomAttribute
    {
        TenantContextService::setTenantId($workspace->getKey());

        return CustomAttribute::query()->create([
            'tenant_id' => $workspace->getKey(),
            'entity_type' => $entityType,
            'code' => $code,
            'name' => $name,
            'type' => $type,
            'sort_order' => 1,
            'active' => true,
        ]);
    }
}

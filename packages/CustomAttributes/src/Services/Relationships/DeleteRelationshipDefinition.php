<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Services\Relationships;

use Illuminate\Support\Facades\DB;
use Relaticle\CustomAttributes\CustomFields;
use Relaticle\CustomAttributes\Enums\CustomFieldsFeature;
use Relaticle\CustomAttributes\Enums\LinkSide;
use Relaticle\CustomAttributes\FeatureSystem\FeatureManager;
use Relaticle\CustomAttributes\Models\CustomField;
use Relaticle\CustomAttributes\Models\CustomFieldRelationship;
use Relaticle\CustomAttributes\Models\Scopes\TenantScope;
use Relaticle\CustomAttributes\Support\CodeGenerator;

final readonly class DeleteRelationshipDefinition
{
    public function execute(CustomFieldRelationship $definition, bool $deleteFields = false): void
    {
        DB::transaction(function () use ($definition, $deleteFields): void {
            $slots = $this->slots($definition);

            // Hosts run without foreign keys often enough (sqlite defaults them off) that the
            // cascade cannot be the only thing removing the edges. The definition delete is not
            // tenant-scoped either, so neither is this one: no context may strand an edge.
            CustomFields::newLinkModel()
                ->newQuery()
                ->withoutGlobalScope(TenantScope::class)
                ->where('relationship_id', $definition->getKey())
                ->delete();

            $definition->delete();

            foreach ($slots as [$field, $side]) {
                if ($deleteFields) {
                    $field->delete();

                    continue;
                }

                $this->keepAsOneWay($definition, $field, $side);
            }
        });
    }

    /**
     * @return array<int, array{0: CustomField, 1: LinkSide}>
     */
    private function slots(CustomFieldRelationship $definition): array
    {
        $fields = CustomFields::newCustomFieldModel()
            ->query()
            ->withDeactivated()
            ->whereKey(array_filter([$definition->from_field_id, $definition->to_field_id]))
            ->get()
            ->keyBy(fn (CustomField $field): string => (string) $field->getKey());

        $slots = [];

        foreach (LinkSide::cases() as $side) {
            $fieldId = $definition->end($side)->fieldId;
            $field = $fields->get((string) $fieldId);

            if (! $field instanceof CustomField) {
                continue;
            }

            $slots[(string) $fieldId] ??= [$field, $side];
        }

        return array_values($slots);
    }

    private function keepAsOneWay(CustomFieldRelationship $definition, CustomField $field, LinkSide $side): void
    {
        $holdsFromSlot = $definition->is_symmetric || $side === LinkSide::From;
        $holdsToSlot = $definition->is_symmetric || $side === LinkSide::To;

        $attributes = [
            'code' => CodeGenerator::generateUniqueRelationshipCode($field->code),
            'from_entity_type' => $definition->from_entity_type,
            'to_entity_type' => $definition->to_entity_type,
            'cardinality' => $definition->cardinality,
            'is_symmetric' => $definition->is_symmetric,
            'from_field_id' => $holdsFromSlot ? $field->getKey() : null,
            'to_field_id' => $holdsToSlot ? $field->getKey() : null,
        ];

        if (FeatureManager::isEnabled(CustomFieldsFeature::SYSTEM_MULTI_TENANCY)) {
            $tenantKey = config('custom-fields.database.column_names.tenant_foreign_key');
            $attributes[$tenantKey] = $definition->{$tenantKey};
        }

        CustomFields::newRelationshipModel()->newQuery()->create($attributes);
    }
}

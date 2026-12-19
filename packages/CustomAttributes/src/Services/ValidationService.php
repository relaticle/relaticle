<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Services;

use Relaticle\CustomAttributes\Enums\FieldDataType;
use Relaticle\CustomAttributes\Facades\CustomAttributesType;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldManager;
use Relaticle\CustomAttributes\Models\CustomAttribute;
use Relaticle\CustomAttributes\Models\CustomAttributeRelationship;
use Relaticle\CustomAttributes\Models\CustomAttributeValue;
use Relaticle\CustomAttributes\Rules\CardinalityRule;
use Relaticle\CustomAttributes\Rules\FitsDecimalPlaces;
use Relaticle\CustomAttributes\Rules\UniqueCustomAttributeValue;
use Relaticle\CustomAttributes\Support\DatabaseFieldConstraints;

/**
 * Service for handling field validation rules and constraints.
 */
final class ValidationService
{
    /**
     * The rules to use when a value is handed straight to a Laravel validator (imports,
     * APIs, jobs): nullable followed by the value rules.
     *
     * @return array<int, mixed>
     */
    public function getValidationRules(CustomAttribute $customAttribute, string|int|null $ignoreEntityId = null): array
    {
        return ['nullable', ...$this->getValueValidationRules($customAttribute, $ignoreEntityId)];
    }

    /**
     * The rules a present value must pass: the field type's defaults, the storage column's
     * limits, and the type-specific rules from the field settings.
     *
     * @return array<int, mixed>
     */
    public function getValueValidationRules(CustomAttribute $customAttribute, string|int|null $ignoreEntityId = null): array
    {
        $rules = $this->mergeAllValidationRules($this->getFieldTypeDefaultRules($customAttribute->type), $customAttribute->type);

        return array_merge($rules, $this->getTypeSpecificRules($customAttribute, $ignoreEntityId));
    }

    /**
     * Get default validation rules that should always be applied for specific field types.
     * These ensure data integrity and proper field behavior regardless of user configuration.
     *
     * Rules are retrieved from:
     * 1. Field type configuration (highest priority)
     * 2. Field type definition's defaultValidationRules
     *
     * @param  string  $fieldType  The field type
     * @return array<int, string> Array of default validation rules
     */
    private function getFieldTypeDefaultRules(string $fieldType): array
    {
        // Get from field type definition's defaultValidationRules
        $fieldTypeManager = resolve(FieldManager::class);
        $fieldTypeInstance = $fieldTypeManager->getFieldTypeInstance($fieldType);

        if ($fieldTypeInstance) {
            $configurator = $fieldTypeInstance->configure();

            return $configurator->getDefaultValidationRules();
        }

        return [];
    }

    /**
     * Get type-specific validation rules based on field settings.
     *
     * @param  CustomAttribute  $customAttribute  The custom attribute
     * @param  string|int|null  $ignoreEntityId  Entity ID to ignore for unique checks
     * @return array<int, mixed> Type-specific validation rules
     */
    private function getTypeSpecificRules(CustomAttribute $customAttribute, string|int|null $ignoreEntityId = null): array
    {
        $rules = [];

        // Handle unique per entity type setting (available for any field type)
        if ($customAttribute->settings->unique_per_entity_type) {
            $rules[] = new UniqueCustomAttributeValue($customAttribute, $ignoreEntityId, exceptHeldValues: true);
        }

        if ($customAttribute->type === 'currency') {
            $rules[] = new FitsDecimalPlaces($customAttribute, $ignoreEntityId);
        }

        // Cardinality is what a relationship slot may hold, so every path that validates a payload checks it.
        if ($customAttribute->relationshipDefinition() instanceof CustomAttributeRelationship) {
            $rules[] = new CardinalityRule($customAttribute, $ignoreEntityId);
        }

        return $rules;
    }

    /**
     * Get validation rules for individual items in multi-value fields.
     * For single-value fields, returns empty array.
     *
     * @param  CustomAttribute  $customAttribute  The custom attribute
     * @return array<int, string> Array of item validation rules
     */
    public function getItemValidationRules(CustomAttribute $customAttribute): array
    {
        $fieldTypeManager = resolve(FieldManager::class);
        $fieldTypeInstance = $fieldTypeManager->getFieldTypeInstance($customAttribute->type);

        if ($fieldTypeInstance) {
            return $fieldTypeInstance->configure()->getDefaultItemValidationRules();
        }

        return [];
    }

    /**
     * Merge field type defaults and database constraints with proper precedence.
     *
     * @param  array<int, string>  $fieldTypeDefaults  Field type default rules
     * @param  string  $fieldType  The field type
     * @return array<int, string> Merged validation rules
     */
    private function mergeAllValidationRules(array $fieldTypeDefaults, string $fieldType): array
    {
        // File types validate the uploaded file, not the stored path, so skip DB constraints
        $fieldTypeData = CustomAttributesType::getFieldType($fieldType);

        if ($fieldTypeData?->dataType === FieldDataType::FILE) {
            return $fieldTypeDefaults;
        }

        $columnName = CustomAttributeValue::getValueColumn($fieldType);

        return DatabaseFieldConstraints::mergeConstraintsWithRules(
            DatabaseFieldConstraints::getConstraintsForColumn($columnName) ?? [],
            $fieldTypeDefaults,
        );
    }
}

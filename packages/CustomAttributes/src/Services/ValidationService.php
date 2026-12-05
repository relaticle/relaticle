<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Services;

use Relaticle\CustomAttributes\Enums\FieldDataType;
use Relaticle\CustomAttributes\Facades\CustomFieldsType;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldManager;
use Relaticle\CustomAttributes\Models\CustomField;
use Relaticle\CustomAttributes\Models\CustomFieldValue;
use Relaticle\CustomAttributes\Rules\FitsDecimalPlaces;
use Relaticle\CustomAttributes\Rules\UniqueCustomFieldValue;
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
    public function getValidationRules(CustomField $customField, string|int|null $ignoreEntityId = null): array
    {
        return ['nullable', ...$this->getValueValidationRules($customField, $ignoreEntityId)];
    }

    /**
     * The rules a present value must pass: the field type's defaults, the storage column's
     * limits, and the type-specific rules from the field settings.
     *
     * @return array<int, mixed>
     */
    public function getValueValidationRules(CustomField $customField, string|int|null $ignoreEntityId = null): array
    {
        $fieldTypeDefaultRules = $this->getFieldTypeDefaultRules($customField->type);

        $isEncrypted = $customField->settings->encrypted ?? false;
        $databaseRules = $this->getDatabaseValidationRules($customField->type, $isEncrypted);

        $rules = $this->mergeAllValidationRules($fieldTypeDefaultRules, $databaseRules, $customField->type);

        return array_merge($rules, $this->getTypeSpecificRules($customField, $ignoreEntityId));
    }

    /**
     * Get all database validation rules for a specific field type.
     * Now uses database column-based validation for better extensibility.
     *
     * @param  string  $fieldType  The field type
     * @param  bool  $isEncrypted  Whether the field is encrypted
     * @return array<int, string> Array of validation rules
     */
    public function getDatabaseValidationRules(string $fieldType, bool $isEncrypted = false): array
    {
        // File types validate the uploaded file, not the stored path
        $fieldTypeData = CustomFieldsType::getFieldType($fieldType);

        if ($fieldTypeData?->dataType === FieldDataType::FILE) {
            return [];
        }

        // Determine the database column for this field type
        $columnName = CustomFieldValue::getValueColumn($fieldType);

        // Get base database rules for this column
        $dbRules = DatabaseFieldConstraints::getValidationRulesForColumn($columnName, $isEncrypted);

        // For JSON fields, add array validation rules
        if ($columnName === 'json_value') {
            $jsonRules = DatabaseFieldConstraints::getJsonValidationRules();

            return array_merge($dbRules, $jsonRules);
        }

        return $dbRules;
    }

    /**
     * Combine two sets of rules, removing duplicates but preserving rule precedence.
     *
     * @param  array<int, mixed>  $primaryRules  Rules that take precedence
     * @param  array<int, mixed>  $secondaryRules  Rules that are overridden by primary rules
     * @return array<int, mixed> Combined rules
     */
    private function combineRules(array $primaryRules, array $secondaryRules): array
    {
        // Extract rule names (without parameters) from primary string rules
        $primaryRuleNames = [];
        foreach ($primaryRules as $rule) {
            if (is_string($rule)) {
                $primaryRuleNames[] = explode(':', $rule, 2)[0];
            }
        }

        // Filter secondary rules to only include those that don't conflict with primary rules
        $filteredSecondaryRules = array_filter($secondaryRules, function (mixed $rule) use ($primaryRuleNames): bool {
            if (! is_string($rule)) {
                return true;
            }

            $ruleName = explode(':', $rule, 2)[0];

            return ! in_array($ruleName, $primaryRuleNames, true);
        });

        // Combine the rules, with primary rules first
        return array_values(array_merge($primaryRules, $filteredSecondaryRules));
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
     * @param  CustomField  $customField  The custom field
     * @param  string|int|null  $ignoreEntityId  Entity ID to ignore for unique checks
     * @return array<int, mixed> Type-specific validation rules
     */
    private function getTypeSpecificRules(CustomField $customField, string|int|null $ignoreEntityId = null): array
    {
        $rules = [];

        // Handle unique per entity type setting (available for any field type)
        if ($customField->settings->unique_per_entity_type) {
            $rules[] = new UniqueCustomFieldValue($customField, $ignoreEntityId, exceptHeldValues: true);
        }

        if ($customField->type === 'currency') {
            $rules[] = new FitsDecimalPlaces($customField, $ignoreEntityId);
        }

        return $rules;
    }

    /**
     * Get validation rules for individual items in multi-value fields.
     * For single-value fields, returns empty array.
     *
     * @param  CustomField  $customField  The custom field
     * @return array<int, string> Array of item validation rules
     */
    public function getItemValidationRules(CustomField $customField): array
    {
        $fieldTypeManager = resolve(FieldManager::class);
        $fieldTypeInstance = $fieldTypeManager->getFieldTypeInstance($customField->type);

        if ($fieldTypeInstance) {
            return $fieldTypeInstance->configure()->getDefaultItemValidationRules();
        }

        return [];
    }

    /**
     * Merge field type defaults and database constraints with proper precedence.
     *
     * @param  array<int, string>  $fieldTypeDefaults  Field type default rules
     * @param  array<int, string>  $databaseRules  Database constraint validation rules
     * @param  string  $fieldType  The field type
     * @return array<int, string> Merged validation rules
     */
    private function mergeAllValidationRules(array $fieldTypeDefaults, array $databaseRules, string $fieldType): array
    {
        $mergedRules = $fieldTypeDefaults;

        // File types validate the uploaded file, not the stored path, so skip DB constraints
        $fieldTypeData = CustomFieldsType::getFieldType($fieldType);

        if ($fieldTypeData?->dataType === FieldDataType::FILE) {
            return $mergedRules;
        }

        // Apply database constraint rules using existing logic
        $columnName = CustomFieldValue::getValueColumn($fieldType);
        $dbConstraints = DatabaseFieldConstraints::getConstraintsForColumn($columnName);

        if ($dbConstraints !== null && $dbConstraints !== []) {
            return DatabaseFieldConstraints::mergeConstraintsWithRules($dbConstraints, $mergedRules);
        }

        // Otherwise, simply combine with database rules
        return $this->combineRules($mergedRules, $databaseRules);
    }
}

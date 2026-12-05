<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Services;

use Relaticle\CustomAttributes\Contracts\ValidationCapability;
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
     * Get the complete validation rule set for a custom field: the presence rule
     * followed by the value rules.
     *
     * This is the rule set to use whenever the value is handed straight to a Laravel
     * validator (imports, APIs, jobs), because nothing else supplies presence there.
     * Filament fields supply their own presence rule and should use
     * {@see self::getValueValidationRules()} instead.
     *
     * @param  CustomField  $customField  The custom field to get validation rules for
     * @param  string|int|null  $ignoreEntityId  Entity ID to ignore for unique checks (when updating)
     * @return array<int, mixed> Presence rule followed by the value rules
     */
    public function getValidationRules(CustomField $customField, string|int|null $ignoreEntityId = null): array
    {
        return [
            $this->getPresenceRule($customField),
            ...$this->getValueValidationRules($customField, $ignoreEntityId),
        ];
    }

    /**
     * Get the presence rule for a custom field.
     *
     * Without it a mapped-but-empty value reaches the validator as null and every
     * type rule (date, numeric, boolean, file, regex) rejects it, while a required
     * field is never enforced at all.
     */
    public function getPresenceRule(CustomField $customField): string
    {
        return $this->isRequired($customField) ? 'required' : 'nullable';
    }

    /**
     * Get the value rules for a custom field: how the value must look when present,
     * with no presence rule. Applies:
     * - User-defined validation rules from the field configuration
     * - Database field constraints based on field type
     * - Type-specific settings (e.g., unique per entity type for email fields)
     * - Special handling for numeric values to prevent database errors
     *
     * @param  CustomField  $customField  The custom field to get validation rules for
     * @param  string|int|null  $ignoreEntityId  Entity ID to ignore for unique checks (when updating)
     * @return array<int, mixed> Combined array of validation rules
     */
    public function getValueValidationRules(CustomField $customField, string|int|null $ignoreEntityId = null): array
    {
        // Get capability-based rules from stored values
        $capabilityRules = $this->getCapabilityRules($customField);

        // Get field type default rules (always applied for data integrity)
        $fieldTypeDefaultRules = $this->getFieldTypeDefaultRules($customField->type);

        // Get database constraint rules based on storage column
        $isEncrypted = $customField->settings->encrypted ?? false;
        $databaseRules = $this->getDatabaseValidationRules($customField->type, $isEncrypted);

        // Merge all rule types
        $rules = $this->mergeAllValidationRules($fieldTypeDefaultRules, $capabilityRules, $databaseRules, $customField->type);

        // Add type-specific rules based on settings
        $typeSpecificRules = $this->getTypeSpecificRules($customField, $ignoreEntityId);

        return array_merge($rules, $typeSpecificRules);
    }

    /**
     * Check if a field is required based on its validation rules.
     *
     * @param  CustomField  $customField  The custom field to check
     * @return bool True if the field is required
     */
    public function isRequired(CustomField $customField): bool
    {
        /** @phpstan-ignore nullsafe.neverNull (AsCollection returns null for null DB values) */
        return (bool) ($customField->validation_rules?->get('required', false));
    }

    /**
     * Get validation rules from a field type's registered capabilities using stored values.
     *
     * @return array<int, string>
     */
    private function getCapabilityRules(CustomField $customField): array
    {
        $fieldTypeManager = resolve(FieldManager::class);
        $fieldTypeInstance = $fieldTypeManager->getFieldTypeInstance($customField->type);

        if (! $fieldTypeInstance) {
            return [];
        }

        $capabilities = $fieldTypeInstance->configure()->data()->validationCapabilities;
        $validationRules = $customField->validation_rules;
        $rules = [];

        foreach ($capabilities as $capabilityClass) {
            /** @var ValidationCapability $capability */
            $capability = resolve($capabilityClass);
            /** @phpstan-ignore nullsafe.neverNull */
            $value = $validationRules?->get($capability->key());

            if ($value !== null) {
                $rules = array_merge($rules, $capability->toRules($value));
            }
        }

        return $rules;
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

        if ($this->isRequired($customField) && $customField->typeData->dataType->isBoolean()) {
            $rules[] = 'accepted';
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
     * Merge field type defaults, user rules, and database constraints with proper precedence.
     * Field type defaults are always applied, user rules can add additional constraints,
     * database constraints provide system-level limits.
     *
     * @param  array<int, string>  $fieldTypeDefaults  Field type default rules
     * @param  array<int, string>  $userRules  User-defined validation rules
     * @param  array<int, string>  $databaseRules  Database constraint validation rules
     * @param  string  $fieldType  The field type
     * @return array<int, string> Merged validation rules
     */
    private function mergeAllValidationRules(array $fieldTypeDefaults, array $userRules, array $databaseRules, string $fieldType): array
    {
        // Start with field type defaults (always applied)
        $mergedRules = $fieldTypeDefaults;

        // Add user rules (can override or supplement defaults)
        $mergedRules = $this->combineRules($mergedRules, $userRules);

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

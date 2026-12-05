<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Enums;

use Relaticle\CustomAttributes\Facades\CustomFieldsType;

/**
 * Clean condition operators with predictable behavior.
 */
enum VisibilityOperator: string
{
    case EQUALS = 'equals';
    case NOT_EQUALS = 'not_equals';
    case CONTAINS = 'contains';
    case NOT_CONTAINS = 'not_contains';
    case GREATER_THAN = 'greater_than';
    case LESS_THAN = 'less_than';
    case IS_EMPTY = 'is_empty';
    case IS_NOT_EMPTY = 'is_not_empty';
    case IS_IN = 'is_in';
    case IS_NOT_IN = 'is_not_in';

    public function getLabel(): string
    {
        return match ($this) {
            self::EQUALS => __('custom-fields::custom-fields.enums.visibility_operator.equals'),
            self::NOT_EQUALS => __('custom-fields::custom-fields.enums.visibility_operator.not_equals'),
            self::CONTAINS => __('custom-fields::custom-fields.enums.visibility_operator.contains'),
            self::NOT_CONTAINS => __('custom-fields::custom-fields.enums.visibility_operator.not_contains'),
            self::GREATER_THAN => __('custom-fields::custom-fields.enums.visibility_operator.greater_than'),
            self::LESS_THAN => __('custom-fields::custom-fields.enums.visibility_operator.less_than'),
            self::IS_EMPTY => __('custom-fields::custom-fields.enums.visibility_operator.is_empty'),
            self::IS_NOT_EMPTY => __('custom-fields::custom-fields.enums.visibility_operator.is_not_empty'),
            self::IS_IN => __('custom-fields::custom-fields.enums.visibility_operator.is_in'),
            self::IS_NOT_IN => __('custom-fields::custom-fields.enums.visibility_operator.is_not_in'),
        };
    }

    public function requiresValue(): bool
    {
        return ! in_array($this, [
            self::IS_EMPTY,
            self::IS_NOT_EMPTY,
        ], true);
    }

    public function evaluate(mixed $fieldValue, mixed $expectedValue): bool
    {
        return match ($this) {
            self::EQUALS => $this->evaluateEquals($fieldValue, $expectedValue),
            self::NOT_EQUALS => ! $this->evaluateEquals($fieldValue, $expectedValue),
            self::CONTAINS => $this->evaluateContains($fieldValue, $expectedValue),
            self::NOT_CONTAINS => ! $this->evaluateContains($fieldValue, $expectedValue),
            self::GREATER_THAN => $this->evaluateGreaterThan($fieldValue, $expectedValue),
            self::LESS_THAN => $this->evaluateLessThan($fieldValue, $expectedValue),
            self::IS_EMPTY => $this->evaluateIsEmpty($fieldValue),
            self::IS_NOT_EMPTY => ! $this->evaluateIsEmpty($fieldValue),
            self::IS_IN => $this->evaluateIsIn($fieldValue, $expectedValue),
            self::IS_NOT_IN => ! $this->evaluateIsIn($fieldValue, $expectedValue),
        };
    }

    /**
     * The arm order here mirrors the JavaScript emitted by FrontendVisibilityService, so a
     * condition resolves the same way on the server and in the live form. Reordering an arm
     * desyncs the two engines.
     */
    private function evaluateEquals(mixed $fieldValue, mixed $expectedValue): bool
    {
        if ($fieldValue === null && $expectedValue === null) {
            return true;
        }

        if ($fieldValue === null || $expectedValue === null) {
            return false;
        }

        // Two collections compare as sets, matching the client's sorted-JSON equality.
        if (is_array($fieldValue) && is_array($expectedValue)) {
            return $this->normalizeSet($fieldValue) === $this->normalizeSet($expectedValue);
        }

        // A multi-value field against a single condition value means membership. Compared on the
        // string form so a field holding [42] still matches the condition a text input stored
        // as '42' - the same coercion the client applies.
        if (is_array($fieldValue)) {
            return in_array($this->stringifyScalar($expectedValue), $this->normalizeSet($fieldValue), true);
        }

        if (is_array($expectedValue)) {
            return false;
        }

        // formatJsValue() emits booleans and the literals 'true'/'false' alike as JS booleans,
        // so the client cannot tell a real bool from its spelling. Compare on the spelling.
        if (is_bool($fieldValue) || is_bool($expectedValue)) {
            return strtolower($this->stringifyScalar($fieldValue)) === strtolower($this->stringifyScalar($expectedValue));
        }

        // Two strings compare as strings, so '42.5' and '42.50' stay distinct.
        if (is_string($fieldValue) && is_string($expectedValue)) {
            return strtolower($fieldValue) === strtolower($expectedValue);
        }

        // Mixed number/numeric-string compares numerically, matching the client's parseFloat
        // branches. A numeric custom field reads back as an int while its condition is stored
        // as the string a text input produced, so strict identity never matched.
        if (is_numeric($fieldValue) && is_numeric($expectedValue)) {
            return (float) $fieldValue === (float) $expectedValue;
        }

        return $fieldValue === $expectedValue;
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return array<int, string>
     */
    private function normalizeSet(array $values): array
    {
        $normalized = array_map($this->stringifyScalar(...), array_values($values));

        sort($normalized);

        return $normalized;
    }

    private function stringifyScalar(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (is_scalar($value)) {
            return (string) $value;
        }

        return serialize($value);
    }

    private function evaluateContains(mixed $fieldValue, mixed $expectedValue): bool
    {
        if ($fieldValue === null || $expectedValue === null) {
            return false;
        }

        // Array contains value
        if (is_array($fieldValue)) {
            if (is_array($expectedValue)) {
                // Check if any expected value is found in any field value
                foreach ($expectedValue as $expected) {
                    foreach ($fieldValue as $field) {
                        if (str_contains(strtolower((string) $field), strtolower((string) $expected))) {
                            return true;
                        }
                    }
                }

                return false;
            }

            return array_any($fieldValue, fn ($value): bool => is_string($value) && str_contains(strtolower($value), strtolower((string) $expectedValue)));
        }

        // String contains substring
        if (is_string($fieldValue) && is_string($expectedValue)) {
            return str_contains(strtolower($fieldValue), strtolower($expectedValue));
        }

        return false;
    }

    private function evaluateGreaterThan(mixed $fieldValue, mixed $expectedValue): bool
    {
        if (! is_numeric($fieldValue) || ! is_numeric($expectedValue)) {
            return false;
        }

        return (float) $fieldValue > (float) $expectedValue;
    }

    private function evaluateLessThan(mixed $fieldValue, mixed $expectedValue): bool
    {
        if (! is_numeric($fieldValue) || ! is_numeric($expectedValue)) {
            return false;
        }

        return (float) $fieldValue < (float) $expectedValue;
    }

    private function evaluateIsEmpty(mixed $fieldValue): bool
    {
        if ($fieldValue === null) {
            return true;
        }

        if (is_string($fieldValue)) {
            return trim($fieldValue) === '';
        }

        if (is_array($fieldValue)) {
            return $fieldValue === [];
        }

        return false;
    }

    private function evaluateIsIn(mixed $fieldValue, mixed $expectedValue): bool
    {
        $haystack = $this->normalizeToStringSet($fieldValue);
        $needles = $this->normalizeToStringSet($expectedValue);

        if ($needles === []) {
            return false;
        }

        return array_intersect($haystack, $needles) !== [];
    }

    /**
     * @return array<int, string>
     */
    private function normalizeToStringSet(mixed $value): array
    {
        if ($value === null) {
            return [];
        }

        $items = is_array($value) ? $value : [$value];

        return array_values(array_unique(array_map(static fn (mixed $item): string => (string) $item, $items)));
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $operator): array => [$operator->value => $operator->getLabel()])
            ->all();
    }

    /**
     * Get compatible operators for a field type.
     *
     * @param  string  $fieldType  The field type
     * @return array<string, string>
     */
    public static function forFieldType(string $fieldType): array
    {
        // For string field types, use the new field type system
        $fieldTypeData = CustomFieldsType::getFieldType($fieldType);

        return $fieldTypeData->getCompatibleOperatorOptions();
    }
}

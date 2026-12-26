<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Support;

use Exception;
use Illuminate\Support\Facades\Log;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Enums\FieldDataType;
use Relaticle\CustomAttributes\Facades\CustomAttributesType;
use Relaticle\CustomAttributes\FieldTypeSystem\BaseFieldType;
use Relaticle\CustomAttributes\Models\CustomAttribute;

/**
 * Handles safe conversion of values to database-compatible formats
 * to prevent issues like numeric overflow.
 */
final class SafeValueConverter
{
    /**
     * Maximum allowable integer for BIGINT in most SQL databases
     */
    public const int MAX_BIGINT = PHP_INT_MAX;

    /**
     * Minimum allowable integer for BIGINT in most SQL databases
     */
    public const int MIN_BIGINT = PHP_INT_MIN;

    /**
     * Safely convert a value to the appropriate type for database storage.
     *
     * @param  mixed  $value  The value to convert
     * @param  string  $fieldType  The field type key (e.g. 'select', 'email')
     * @param  CustomAttribute|null  $customAttribute  When given, string values are normalized for this field
     * @return mixed The converted value
     */
    public static function toDbSafe(mixed $value, string $fieldType, ?CustomAttribute $customAttribute = null): mixed
    {
        $fieldTypeData = CustomAttributesType::getFieldType($fieldType);

        if ($fieldTypeData === null) {
            return $value;
        }

        $converted = self::convertByDataType($value, $fieldTypeData->dataType);
        $definition = CustomAttributesType::getFieldTypeInstance($fieldType);

        if (! $customAttribute instanceof CustomAttribute || ! $definition instanceof BaseFieldType) {
            return $converted;
        }

        if (is_array($converted)) {
            if (collect($converted)->contains(fn (mixed $item): bool => is_array($item))) {
                return $converted;
            }

            // The index on json_value casts it to jsonb, which rejects a NUL character.
            return collect($converted)
                ->map(fn (mixed $item): mixed => is_string($item) ? str_replace("\0", '', $item) : $item)
                ->map(fn (mixed $item): mixed => is_string($item) && $item !== '' ? $definition->normalize($item, $customAttribute) : $item)
                ->reject(fn (mixed $item): bool => $item === '')
                ->unique(strict: true)
                ->values()
                ->all();
        }

        if (! is_string($converted) || $converted === '') {
            return $converted;
        }

        $normalized = $definition->normalize($converted, $customAttribute);

        return $normalized === '' ? null : $normalized;
    }

    public static function convertByDataType(mixed $value, FieldDataType $dataType): mixed
    {
        return match ($dataType) {
            FieldDataType::NUMERIC => self::toSafeInteger($value),
            FieldDataType::SINGLE_CHOICE => CustomAttributes::optionModelUsesStringKeys()
                ? self::toSafeString($value)
                : self::toSafeInteger($value),
            FieldDataType::FLOAT => self::toSafeFloat($value),
            FieldDataType::MULTI_CHOICE => self::toSafeArray($value),
            FieldDataType::BOOLEAN => self::toSafeBoolean($value),
            default => $value,
        };
    }

    /**
     * Convert a value to a safe integer within BIGINT bounds.
     *
     * @param  mixed  $value  The value to convert
     * @return int|null The safe integer value or null if invalid
     */
    public static function toSafeInteger(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        // Handle string numbers including scientific notation
        if (is_string($value) && preg_match('/^-?[0-9.]+(?:e[+-]?[0-9]+)?$/i', $value)) {
            // Convert to float first to handle scientific notation
            $floatVal = (float) $value;
            // Check bounds
            if ($floatVal > self::MAX_BIGINT) {
                Log::warning(sprintf('Integer value too large for database: %s, clamping to max BIGINT', $value));

                return (int) self::MAX_BIGINT;
            }

            // Check bounds
            if ($floatVal < self::MIN_BIGINT) {
                Log::warning(sprintf('Integer value too small for database: %s, clamping to min BIGINT', $value));

                return (int) self::MIN_BIGINT;
            }

            // Ensure we return an integer by explicit casting
            return (int) $floatVal;
        }

        // For numeric values, check bounds directly
        if (is_numeric($value)) {
            $numericVal = (float) $value;
            if ($numericVal > self::MAX_BIGINT) {
                return (int) self::MAX_BIGINT;
            }

            if ($numericVal < self::MIN_BIGINT) {
                return (int) self::MIN_BIGINT;
            }

            // Explicitly cast to integer to ensure the correct return type
            return (int) $numericVal;
        }

        // For non-numeric values, return null
        return null;
    }

    /**
     * Convert a value to a safe float within database bounds.
     *
     * @param  mixed  $value  The value to convert
     * @return float|null The safe float value or null if invalid
     */
    public static function toSafeFloat(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_string($value) && preg_match('/^-?[0-9.]+(?:e[+-]?[0-9]+)?$/i', $value)) {
            return (float) $value;
        }

        if (is_numeric($value)) {
            return (float) $value;
        }

        return null;
    }

    /**
     * Convert a value to a safe boolean (0 or 1) for database storage.
     *
     * @param  mixed  $value  The value to convert
     * @return int|null The boolean value as 0/1 or null if empty
     */
    public static function toSafeBoolean(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_bool($value)) {
            return $value ? 1 : 0;
        }

        if (is_string($value)) {
            return in_array(mb_strtolower(trim($value)), ['true', '1', 'yes', 'on'], true) ? 1 : 0;
        }

        return $value ? 1 : 0;
    }

    /**
     * Convert a value to a safe string.
     *
     * @param  mixed  $value  The value to convert
     * @return string|null The string value or null if empty
     */
    public static function toSafeString(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (string) $value;
    }

    /**
     * Convert a value to a safe array for JSON storage.
     *
     * @param  mixed  $value  The value to convert
     * @return array<int, mixed>|null The safe array value or null if invalid
     */
    public static function toSafeArray(mixed $value): ?array
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_string($value)) {
            try {
                $decoded = json_decode($value, true);
                if (is_array($decoded)) {
                    return $decoded;
                }
            } catch (Exception $e) {
                Log::warning('Failed to decode JSON value: '.$e->getMessage());
            }

            // Fallback for string - try to split by comma
            return array_map(trim(...), explode(',', $value));
        }

        if (is_array($value)) {
            return $value;
        }

        // If it's a single non-array value, wrap it in an array
        return [$value];
    }
}

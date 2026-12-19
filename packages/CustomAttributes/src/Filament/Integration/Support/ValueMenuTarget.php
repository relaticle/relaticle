<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Support;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Enums\FieldDataType;
use Relaticle\CustomAttributes\Facades\CustomAttributesType;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomAttributes;
use Relaticle\CustomAttributes\Models\CustomAttribute;
use Relaticle\CustomAttributes\Models\CustomAttributeOption;
use Relaticle\CustomAttributes\Models\CustomAttributeValue;

final readonly class ValueMenuTarget
{
    /** @return array<string, string|true> */
    public static function attributes(mixed $record, CustomAttribute $attribute): array
    {
        if (! $record instanceof Model || ! $record instanceof HasCustomAttributes || ! $record->exists || $attribute->requiresRelationship()
            || ! CustomAttributes::writesValues()) {
            return [];
        }

        $copy = self::copy($record, $attribute);

        return [
            'data-value-menu' => (string) $attribute->getKey(),
            'data-value-menu-record' => self::key($record),
            ...($copy === null ? [] : ['data-value-menu-copy' => e($copy)]),
            ...($attribute->settings->read_only || Gate::denies('update', $record) ? ['data-value-menu-locked' => true] : []),
        ];
    }

    public static function key(Model $record): string
    {
        return $record->getMorphClass().':'.$record->getKey();
    }

    // The stored value in the form a paste accepts. Long text and rich text copy what the cell shows.
    private static function copy(Model $record, CustomAttribute $attribute): ?string
    {
        $values = $record->relationLoaded('customAttributeValues') ? $record->getRelation('customAttributeValues') : null;
        $row = $values instanceof Collection ? $values->firstWhere('custom_attribute_id', $attribute->getKey()) : null;
        if (! $row instanceof CustomAttributeValue || $attribute->settings->encrypted) {
            return null;
        }

        $value = $row->getAttribute(CustomAttributeValue::getValueColumn($attribute->type));
        if ($value === null) {
            return null;
        }

        return match (CustomAttributesType::getFieldType($attribute->type)?->dataType) {
            FieldDataType::SINGLE_CHOICE => self::label($attribute, $value),
            FieldDataType::MULTI_CHOICE => self::list($attribute, $value),
            FieldDataType::BOOLEAN => $value ? '1' : '0',
            FieldDataType::NUMERIC, FieldDataType::FLOAT => is_numeric($value) ? self::number(0 + $value) : null,
            FieldDataType::DATE => $value instanceof CarbonInterface ? $value->toDateString() : (string) $value,
            FieldDataType::DATE_TIME => $value instanceof CarbonInterface ? $value->toIso8601ZuluString() : (string) $value,
            FieldDataType::STRING => is_scalar($value) ? (string) $value : null,
            default => null,
        };
    }

    private static function list(CustomAttribute $attribute, mixed $value): ?string
    {
        $items = match (true) {
            $value instanceof Arrayable => $value->toArray(),
            is_array($value) => $value,
            default => [$value],
        };

        return json_encode(array_map(static fn (mixed $item): string => self::label($attribute, $item), array_values($items)), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: null;
    }

    private static function number(int|float $number): string
    {
        return is_float($number) && floor($number) === $number && abs($number) < 1e15 ? (string) (int) $number : (string) $number;
    }

    private static function label(CustomAttribute $attribute, mixed $value): string
    {
        $option = $attribute->relationLoaded('options')
            ? $attribute->getRelation('options')->first(static fn (CustomAttributeOption $option): bool => (string) $option->getKey() === (string) $value)
            : null;

        return $option instanceof CustomAttributeOption ? (string) $option->name : (string) $value;
    }
}

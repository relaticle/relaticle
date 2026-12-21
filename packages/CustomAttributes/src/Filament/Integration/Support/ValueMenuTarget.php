<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Support;

use Carbon\CarbonInterface;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Relaticle\CustomAttributes\Contracts\TracksPendingValues;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Data\ValueAction;
use Relaticle\CustomAttributes\Enums\FieldDataType;
use Relaticle\CustomAttributes\Enums\WriteSource;
use Relaticle\CustomAttributes\Facades\CustomAttributesType;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomAttributes;
use Relaticle\CustomAttributes\Models\CustomAttribute;
use Relaticle\CustomAttributes\Models\CustomAttributeOption;
use Relaticle\CustomAttributes\Models\CustomAttributeValue;

final readonly class ValueMenuTarget
{
    /** @return array<string, string|true> */
    public static function attributes(mixed $record, CustomAttribute $attribute, mixed $livewire = null): array
    {
        if (! $record instanceof Model || ! $record instanceof HasCustomAttributes || ! $record->exists || $attribute->requiresRelationship()
            || ! CustomAttributes::writesValues()) {
            return [];
        }

        $copy = self::copy($record, $attribute);
        $locked = $attribute->settings->read_only || Gate::denies('update', $record);

        return [
            'data-value-menu' => (string) $attribute->getKey(),
            'data-value-menu-record' => self::key($record),
            ...($copy === null ? [] : ['data-value-menu-copy' => e($copy)]),
            ...($locked ? ['data-value-menu-locked' => true] : self::actions($record, $attribute, $livewire)),
        ];
    }

    /** @return array<string, string> */
    private static function actions(Model $record, CustomAttribute $attribute, mixed $livewire): array
    {
        $action = CustomAttributes::valueActionFor($attribute);
        if (! $action instanceof ValueAction) {
            return [];
        }

        $value = SourceMark::value($record, $attribute);
        $pending = $livewire instanceof TracksPendingValues && $livewire->isValuePending((string) $attribute->getKey(), self::key($record));

        return [
            'data-value-actions' => $action->name,
            ...(! $value instanceof CustomAttributeValue || $value->source === WriteSource::Ai ? ['data-value-hover' => $action->name] : []),
            ...($pending ? ['data-value-pending' => e(($action->pendingLabel)())] : []),
        ];
    }

    public static function key(Model $record): string
    {
        return $record->getMorphClass().':'.$record->getKey();
    }

    // What the cell shows, with one item per line, so another app gets plain text and a paste reads it back.
    private static function copy(Model $record, CustomAttribute $attribute): ?string
    {
        $values = $record->relationLoaded('customAttributeValues') ? $record->getRelation('customAttributeValues') : null;
        $row = $values instanceof Collection ? $values->firstWhere('custom_attribute_id', $attribute->getKey()) : null;
        $fieldType = CustomAttributesType::getFieldType($attribute->type);
        if (! $row instanceof CustomAttributeValue || $attribute->settings->encrypted || $fieldType === null) {
            return null;
        }

        $value = $row->getAttribute(CustomAttributeValue::getValueColumn($attribute->type));
        if ($value === null) {
            return null;
        }

        return match ($fieldType->dataType) {
            FieldDataType::SINGLE_CHOICE => self::label($attribute, $value),
            FieldDataType::MULTI_CHOICE => self::list($attribute, $value),
            FieldDataType::BOOLEAN => (string) __($value ? 'Yes' : 'No'),
            FieldDataType::NUMERIC, FieldDataType::FLOAT => is_numeric($value) ? self::number(0 + $value) : null,
            FieldDataType::DATE => $value instanceof CarbonInterface ? $value->format(CustomAttributes::dateDisplayFormat() ?? 'M j, Y') : (string) $value,
            FieldDataType::DATE_TIME => $value instanceof CarbonInterface
                ? $value->setTimezone(FilamentTimezone::get())->format(CustomAttributes::dateTimeDisplayFormat() ?? 'M j, Y H:i:s')
                : (string) $value,
            FieldDataType::STRING => is_scalar($value) ? (string) $value : null,
            default => null,
        };
    }

    private static function list(CustomAttribute $attribute, mixed $value): string
    {
        $items = match (true) {
            $value instanceof Arrayable => $value->toArray(),
            is_array($value) => $value,
            default => [$value],
        };

        return implode("\n", array_map(static fn (mixed $item): string => self::label($attribute, $item), array_values($items)));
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

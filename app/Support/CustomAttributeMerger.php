<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomAttributes;
use Relaticle\CustomAttributes\Models\CustomAttributeValue;

/**
 * Merges partial custom_attributes with existing values before update.
 *
 * The custom-attributes package's saveCustomAttributes() iterates ALL defined fields
 * and writes null for any not present in the submitted array. This helper
 * loads the model's current values and merges submitted fields on top,
 * so omitted fields are preserved.
 */
final readonly class CustomAttributeMerger
{
    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    public static function merge(Model $model, array $attributes): array
    {
        if (! isset($attributes['custom_attributes']) || ! is_array($attributes['custom_attributes'])) {
            return $attributes;
        }

        if (! $model instanceof HasCustomAttributes) {
            return $attributes;
        }

        $model->loadMissing('customAttributeValues.customAttribute');

        /** @var \Illuminate\Database\Eloquent\Collection<int, CustomAttributeValue> $values */
        $values = $model->getRelation('customAttributeValues');

        $existing = $values
            /** @phpstan-ignore notIdentical.alwaysTrue (orphaned values can exist when a custom attribute is deleted) */
            ->filter(fn (CustomAttributeValue $v): bool => $v->customAttribute !== null)
            ->mapWithKeys(fn (CustomAttributeValue $v): array => [
                $v->customAttribute->code => $v->customAttribute->settings->encrypted
                    ? $model->getCustomAttributeValue($v->customAttribute)
                    : self::normalizeValue($v->getValue()),
            ])
            ->all();

        $attributes['custom_attributes'] = array_merge($existing, $attributes['custom_attributes']);

        return $attributes;
    }

    /**
     * Normalize getValue() output to the input format saveCustomAttributes() expects.
     *
     * getValue() returns Collection for multi-choice fields (link, email, phone),
     * but saveCustomAttributes() expects plain arrays.
     */
    private static function normalizeValue(mixed $value): mixed
    {
        if ($value instanceof Collection) {
            return $value->all();
        }

        return $value;
    }
}

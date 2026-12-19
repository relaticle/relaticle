<?php

declare(strict_types=1);

namespace App\Support\CustomAttributes;

use App\Models\CustomAttribute;
use Relaticle\CustomAttributes\Facades\CustomAttributesType;
use Relaticle\CustomAttributes\FieldTypeSystem\BaseFieldType;

final readonly class CanonicalValue
{
    private const string PHONE_PATTERN = '/^\+\d{1,15}(;ext=\d+)?$/';

    public static function isPhone(CustomAttribute $field, string $value): bool
    {
        return preg_match(self::PHONE_PATTERN, self::of($field, $value)) === 1;
    }

    public static function of(CustomAttribute $field, string $value): string
    {
        $type = CustomAttributesType::getFieldTypeInstance($field->type);

        return $type instanceof BaseFieldType ? $type->normalize($value, $field) : $value;
    }

    /**
     * @return list<string>
     */
    public static function spellings(CustomAttribute $field, string $value): array
    {
        $value = trim($value);

        $type = CustomAttributesType::getFieldTypeInstance($field->type);
        $equivalents = $type instanceof BaseFieldType ? $type->equivalentValues($value, $field) : [];

        return array_values(array_unique([self::of($field, $value), ...$equivalents, $value]));
    }

    /**
     * @return array<int, string>
     */
    public static function each(CustomAttribute $field, mixed $value): array
    {
        return collect(is_iterable($value) ? $value : [$value])
            ->filter(fn (mixed $item): bool => filled($item))
            ->map(fn (mixed $item): string => self::of($field, (string) $item))
            ->reject(fn (string $item): bool => $item === '')
            ->unique(strict: true)
            ->values()
            ->all();
    }
}

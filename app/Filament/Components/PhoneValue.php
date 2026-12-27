<?php

declare(strict_types=1);

namespace App\Filament\Components;

use App\Enums\CustomAttributeType;
use App\Models\CustomAttribute;
use Relaticle\CustomAttributes\Contracts\ValueResolvers;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomAttributes;

/**
 * An attribute's value as one short line of plain text, for the rows and headers a phone has room for.
 */
final readonly class PhoneValue
{
    public static function of(HasCustomAttributes $record, CustomAttribute $field): ?string
    {
        $value = resolve(ValueResolvers::class)->resolve($record, $field);

        return match (true) {
            blank($value) => null,
            is_bool($value) => $value ? $field->name : null,
            $field->type === CustomAttributeType::CURRENCY->value => $field->formatAmount((float) $value, trimsWholeAmounts: true),
            is_iterable($value) => collect($value)->join(', '),
            default => trim(strip_tags((string) $value)),
        };
    }
}

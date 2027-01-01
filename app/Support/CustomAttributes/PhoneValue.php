<?php

declare(strict_types=1);

namespace App\Support\CustomAttributes;

use App\Enums\CustomAttributeType;
use App\Models\CustomAttribute;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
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

    // A phone row has room for "Dec 28" and "3d ago". The full date is on the record.
    public static function date(Model $record, string $name, ?CustomAttribute $attribute, string $zone): ?string
    {
        $date = $attribute instanceof CustomAttribute && $record instanceof HasCustomAttributes
            ? $record->getCustomAttributeValue($attribute)
            : $record->getAttribute($name);

        if (! $date instanceof CarbonInterface) {
            return null;
        }

        if ($name === Model::UPDATED_AT) {
            return $date->diffForHumans(short: true);
        }

        if (! $attribute?->isDateField()) {
            $date = $date->setTimezone($zone);
        }

        return $date->isoFormat($date->year === now($zone)->year ? __('formats.iso.date_without_year') : 'll');
    }
}

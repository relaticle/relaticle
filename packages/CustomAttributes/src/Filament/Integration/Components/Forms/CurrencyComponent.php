<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Forms;

use Filament\Forms\Components\TextInput;
use Illuminate\Support\Str;
use NumberFormatter;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractFormComponent;
use Relaticle\CustomAttributes\Models\CustomAttribute;

final readonly class CurrencyComponent extends AbstractFormComponent
{
    public function create(CustomAttribute $customAttribute): TextInput
    {
        $decimalPlaces = $customAttribute->getDecimalPlaces();
        $currencyCode = $customAttribute->getCurrencyCode();
        $prefix = $this->getCurrencySymbol($currencyCode, $customAttribute->getCurrencyDisplayType());

        return TextInput::make($customAttribute->getFieldName())
            ->prefix($prefix)
            ->numeric()
            ->inputMode('decimal')
            ->step(fn (mixed $state): float|int|string => $this->fitsDecimalPlaces($state, $decimalPlaces)
                ? ($decimalPlaces > 0 ? 1 / (10 ** $decimalPlaces) : 1)
                : 'any')
            ->formatStateUsing(function (mixed $state) use ($decimalPlaces): ?string {
                if ($state === null || $state === '') {
                    return null;
                }

                return number_format((float) $state, $decimalPlaces);
            })
            ->dehydrateStateUsing(function (mixed $state): ?float {
                if ($state === null || $state === '') {
                    return null;
                }

                return Str::of($state)->replace(',', '')->toFloat();
            });
    }

    private function fitsDecimalPlaces(mixed $state, int $decimalPlaces): bool
    {
        if (! is_numeric($state)) {
            return true;
        }

        return round((float) $state, $decimalPlaces) === (float) $state;
    }

    private function getCurrencySymbol(string $currencyCode, string $displayType): string
    {
        if ($displayType === 'code') {
            return $currencyCode;
        }

        if (! class_exists(NumberFormatter::class)) {
            return $currencyCode;
        }

        $formatter = new NumberFormatter('en_US', NumberFormatter::CURRENCY);
        $formatter->setAttribute(NumberFormatter::FRACTION_DIGITS, 0);

        $formatted = $formatter->formatCurrency(0, $currencyCode);

        if ($formatted === false) {
            return $currencyCode;
        }

        $symbol = str_replace(['0', ' ', "\xC2\xA0"], '', $formatted);

        if ($symbol === '') {
            return $currencyCode;
        }

        return $symbol;
    }
}

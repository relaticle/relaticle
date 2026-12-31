<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Forms;

use Filament\Forms\Components\TextInput;
use Illuminate\Support\Str;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractFormComponent;
use Relaticle\CustomAttributes\Models\CustomAttribute;

final readonly class CurrencyComponent extends AbstractFormComponent
{
    public function create(CustomAttribute $customAttribute): TextInput
    {
        $decimalPlaces = $customAttribute->getDecimalPlaces();

        return TextInput::make($customAttribute->getFieldName())
            ->prefix($customAttribute->currencyPrefix())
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
}

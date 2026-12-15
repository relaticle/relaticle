<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\FieldTypeSystem\Definitions;

use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Utilities\Get;
use NumberFormatter;
use Relaticle\CustomAttributes\Data\Settings\CurrencyFieldSettingsData;
use Relaticle\CustomAttributes\FieldTypeSystem\BaseFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldSchema;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\CurrencyComponent;
use Relaticle\CustomAttributes\Filament\Integration\Components\Infolists\CurrencyEntry;
use Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Columns\CurrencyColumn;
use Relaticle\CustomAttributes\Support\CurrencyProvider;

final class CurrencyFieldType extends BaseFieldType
{
    public function configure(): FieldSchema
    {
        return FieldSchema::float()
            ->key('currency')
            ->label(__('custom-attributes::custom-attributes.field_types.currency'))
            ->icon('lucide-banknote')
            ->formComponent(CurrencyComponent::class)
            ->tableColumn(CurrencyColumn::class)
            ->infolistEntry(CurrencyEntry::class)
            ->priority(25)
            ->withSettings(
                CurrencyFieldSettingsData::class,
                fn (): array => $this->settingsSchema(),
            )
            ->exportTransformer(function (mixed $value): ?string {
                if ($value === null) {
                    return null;
                }

                return rtrim(rtrim(number_format((float) $value, 10, '.', ''), '0'), '.');
            });
    }

    /**
     * @return array<int, Component>
     */
    private function settingsSchema(): array
    {
        $defaultCode = config('custom-attributes.currency.default_code', 'USD');

        return [
            Fieldset::make(__('custom-attributes::custom-attributes.currency.fieldset'))
                ->columnSpanFull()
                ->columns(2)
                ->schema([
                    Select::make('settings.additional.currency_code')
                        ->label(__('custom-attributes::custom-attributes.currency.currency'))
                        ->searchable()
                        ->options(fn (): array => CurrencyProvider::getOptions())
                        ->afterStateHydrated(function (Select $component, mixed $state) use ($defaultCode): void {
                            if (blank($state)) {
                                $component->state($defaultCode);
                            }
                        })
                        ->required()
                        ->live(),

                    Select::make('settings.additional.display_type')
                        ->label(__('custom-attributes::custom-attributes.currency.display'))
                        ->options([
                            'symbol' => __('custom-attributes::custom-attributes.currency.display_options.symbol'),
                            'code' => __('custom-attributes::custom-attributes.currency.display_options.code'),
                        ])
                        ->afterStateHydrated(function (Select $component, mixed $state): void {
                            if (blank($state)) {
                                $component->state('symbol');
                            }
                        })
                        ->required(),

                    Select::make('settings.additional.decimal_places')
                        ->label(__('custom-attributes::custom-attributes.currency.decimal_places'))
                        ->helperText(__('custom-attributes::custom-attributes.currency.decimal_places_helper'))
                        ->options(function (Get $get): array {
                            $code = $get('settings.additional.currency_code') ?? 'USD';

                            $options = [];

                            foreach ([0, 2, 3, 4] as $digits) {
                                $sample = number_format(1200.50, $digits);

                                if (class_exists(NumberFormatter::class)) {
                                    $formatter = new NumberFormatter('en_US', NumberFormatter::CURRENCY);
                                    $formatter->setAttribute(NumberFormatter::FRACTION_DIGITS, $digits);

                                    $formatted = $formatter->formatCurrency(1200.50, $code);

                                    if ($formatted !== false) {
                                        $sample = $formatted;
                                    }
                                }

                                $label = $digits === 0 ? 'No decimals' : $digits.' decimals';
                                $options[(string) $digits] = sprintf('%s (%s)', $label, $sample);
                            }

                            return $options;
                        })
                        ->afterStateHydrated(function (Select $component, mixed $state, Get $get): void {
                            if ($state !== null) {
                                $component->state((string) $state);

                                return;
                            }

                            $code = $get('settings.additional.currency_code') ?? 'USD';
                            $component->state((string) CurrencyProvider::getDecimalDigits($code));
                        })
                        ->required(),

                ]),
        ];
    }
}

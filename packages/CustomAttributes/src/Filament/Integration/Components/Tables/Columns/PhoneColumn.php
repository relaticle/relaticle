<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Columns;

use Filament\Tables\Columns\TextColumn as BaseTextColumn;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractTableColumn;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Tables\ConfiguresColumnLabel;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Tables\ConfiguresLinkedValues;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Tables\ConfiguresSearchable;
use Relaticle\CustomAttributes\Models\CustomAttribute;
use Relaticle\CustomAttributes\Services\Phone\CountryPhoneService;

final class PhoneColumn extends AbstractTableColumn
{
    use ConfiguresColumnLabel;
    use ConfiguresLinkedValues;
    use ConfiguresSearchable;

    public function __construct(
        private readonly CountryPhoneService $phoneService,
    ) {}

    public function make(CustomAttribute $customAttribute): BaseTextColumn
    {
        $column = BaseTextColumn::make($customAttribute->getFieldName())->width('180px');

        $this->configureLabel($column, $customAttribute);
        $this->configureSearchable($column, $customAttribute);

        return $this->configureLinkedValues(
            $column,
            $customAttribute,
            __('custom-attributes::custom-attributes.values.all_phones'),
            function (mixed $phone): ?array {
                $entry = $this->normalizeEntry($phone);

                return $entry['display'] === ''
                    ? null
                    : ['href' => 'tel:'.$entry['tel'], 'label' => $entry['display'], 'copy' => $entry['display'], 'external' => false];
            },
        );
    }

    /**
     * Normalize phone entry to {country, number, display, tel} format.
     *
     * @return array{country: string, number: string, display: string, tel: string}
     */
    private function normalizeEntry(mixed $entry): array
    {
        $defaultCountry = $this->phoneService->detectCountryFromLocale();

        if (is_string($entry) && ($entry !== '' && $entry !== '0')) {
            // E.164 string format
            $parsed = $this->phoneService->parseE164($entry, $defaultCountry);

            return [
                'country' => $parsed['country'],
                'number' => $parsed['number'],
                'display' => $this->phoneService->formatForDisplay($entry),
                'tel' => $this->phoneService->dialNumber($entry),
            ];
        }

        if (is_array($entry) && filled($entry['number'])) {
            // Object format with country and number
            $country = $entry['country'] ?? $defaultCountry;
            $countryCode = $this->phoneService->getCallingCode($country);
            $display = '+'.$countryCode.' '.$entry['number'];
            $digitsOnly = preg_replace('/[^0-9]/', '', $entry['number']);

            return [
                'country' => $country,
                'number' => $entry['number'],
                'display' => $display,
                'tel' => '+'.$countryCode.$digitsOnly,
            ];
        }

        return [
            'country' => $defaultCountry,
            'number' => '',
            'display' => '',
            'tel' => '',
        ];
    }
}

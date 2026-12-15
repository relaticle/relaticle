<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Forms;

use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractFormComponent;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\PhoneInput\PhoneInputComponent;
use Relaticle\CustomAttributes\Models\CustomAttribute;
use Relaticle\CustomAttributes\Services\Phone\CountryPhoneService;

final readonly class PhoneComponent extends AbstractFormComponent
{
    public function create(CustomAttribute $customAttribute): PhoneInputComponent
    {
        $allowMultiple = $customAttribute->settings->allow_multiple ?? false;
        $maxValues = $allowMultiple
            ? ($customAttribute->settings->max_values ?? 10)
            : 1;

        return PhoneInputComponent::make($customAttribute->getFieldName())
            ->allowMultiple($allowMultiple)
            ->maxValues($maxValues)
            ->addLabel(__('custom-attributes::custom-attributes.phone.add_phone_placeholder'))
            ->placeholder(__('custom-attributes::custom-attributes.phone.add_phone_placeholder'))
            ->nestedRecursiveRules(['phone:AUTO', 'distinct'])
            ->rules(['array', 'max:'.$maxValues]);
    }

    /**
     * Transform E.164 strings from storage into {country, number} objects for the UI.
     */
    protected function transformHydratedValue(mixed $value, CustomAttribute $customAttribute): mixed
    {
        if (! is_array($value)) {
            $value = filled($value) ? [$value] : [];
        }

        if ($value === []) {
            $defaultCountry = resolve(CountryPhoneService::class)->detectCountryFromLocale();

            return [['country' => $defaultCountry, 'number' => '']];
        }

        $service = resolve(CountryPhoneService::class);
        $defaultCountry = $service->detectCountryFromLocale();

        return array_map(
            fn (mixed $e164): array => is_string($e164)
                ? $service->parseE164($e164, $defaultCountry)
                : (is_array($e164) ? $e164 : ['country' => $defaultCountry, 'number' => '']),
            $value
        );
    }
}

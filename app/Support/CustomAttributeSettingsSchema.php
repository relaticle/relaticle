<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\CustomAttribute;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Relaticle\CustomAttributes\Data\CustomAttributeSettingsData;
use Relaticle\CustomAttributes\Data\FieldTypeData;
use Relaticle\CustomAttributes\Data\Settings\CurrencyFieldSettingsData;
use Relaticle\CustomAttributes\Enums\CustomAttributesFeature;
use Relaticle\CustomAttributes\Facades\CustomAttributesType;
use Relaticle\CustomAttributes\FeatureSystem\FeatureManager;
use Relaticle\CustomAttributes\Support\CurrencyProvider;
use Relaticle\Enrichment\Data\AutofillSetting;

final readonly class CustomAttributeSettingsSchema
{
    public const array RETIRED = ['searchable', 'visible_in_list', 'visible_in_view', 'list_toggleable_hidden', 'encrypted'];

    private const array CURRENCY_DISPLAY_TYPES = ['symbol', 'code'];

    private const array CURRENCY_DECIMAL_PLACES = [0, 2, 3, 4];

    private const int MIN_MAX_VALUES = 1;

    private const int MAX_MAX_VALUES = 20;

    private const array LABEL_KEYS = [
        // Retired settings, kept so old activity log entries still label them.
        'visible_in_list' => 'custom-attributes::custom-attributes.field.form.visible_in_list',
        'visible_in_view' => 'custom-attributes::custom-attributes.field.form.visible_in_view',
        'list_toggleable_hidden' => 'custom-attributes::custom-attributes.field.form.list_toggleable_hidden',
        'searchable' => 'custom-attributes::custom-attributes.field.form.searchable',
        'enable_option_colors' => 'custom-attributes::custom-attributes.field.form.enable_option_colors',
        'allow_multiple' => 'custom-attributes::custom-attributes.field.form.allow_multiple',
        'max_values' => 'custom-attributes::custom-attributes.field.form.max_values',
        'unique_per_entity_type' => 'custom-attributes::custom-attributes.field.form.unique_per_entity_type',
        'currency_code' => 'custom-attributes::custom-attributes.currency.currency',
        'display_type' => 'custom-attributes::custom-attributes.currency.display',
        'decimal_places' => 'custom-attributes::custom-attributes.currency.decimal_places',
        AutofillSetting::KEY => 'enrichment::enrichment.autofill.label',
    ];

    /**
     * @param  array<string, mixed>  $incoming
     * @return array<string, array<int, mixed>>
     */
    public static function rules(CustomAttribute $field, array $incoming = []): array
    {
        $type = CustomAttributesType::getFieldType($field->type);
        $resulting = array_merge(self::values($field), $incoming);

        $rules = [];

        if (FeatureManager::isEnabled(CustomAttributesFeature::FIELD_OPTION_COLORS) && $type?->supportsOptionColors === true) {
            $rules['enable_option_colors'] = ['boolean'];
        }

        if (FeatureManager::isEnabled(CustomAttributesFeature::FIELD_MULTI_VALUE) && $type?->supportsMultiValue === true) {
            $rules['allow_multiple'] = ['boolean'];

            if (! $type->requiresRelationship && (bool) $resulting['allow_multiple']) {
                $rules['max_values'] = ['integer', 'min:'.self::MIN_MAX_VALUES, 'max:'.self::MAX_MAX_VALUES];
            }
        }

        if (FeatureManager::isEnabled(CustomAttributesFeature::FIELD_UNIQUE_VALUE) && $type?->supportsUniqueConstraint === true && ! $field->isSystemDefined()) {
            $rules['unique_per_entity_type'] = ['boolean'];
        }

        return Arr::except([...$rules, ...self::typeRules($type), ...AutofillSetting::settingRules($field)], self::RETIRED);
    }

    /**
     * @return array<string, mixed>
     */
    public static function current(CustomAttribute $field): array
    {
        return array_intersect_key(self::values($field), self::rules($field));
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    public static function apply(CustomAttribute $field, array $settings): CustomAttributeSettingsData
    {
        $data = clone $field->settings;
        $typeKeys = array_keys(self::typeRules(CustomAttributesType::getFieldType($field->type)));
        $touchesTypeSettings = array_intersect_key($settings, array_flip($typeKeys)) !== [];
        $autofill = Arr::pull($settings, AutofillSetting::KEY);

        // Pinning every type default keeps the decimals when only the currency changes.
        $additional = $touchesTypeSettings
            ? [...$data->additional, ...self::typeValues($field)]
            : $data->additional;

        foreach ($settings as $key => $value) {
            if (in_array($key, $typeKeys, true)) {
                $additional[$key] = $value;

                continue;
            }

            $data->{$key} = $value;
        }

        if (is_array($autofill)) {
            $additional[AutofillSetting::KEY] = AutofillSetting::fromAdditional([AutofillSetting::KEY => $autofill])->stored();
        }

        $data->additional = $additional;

        return $data;
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    public static function withImpliedChanges(CustomAttribute $field, array $settings): array
    {
        $enablesMultiple = ($settings['allow_multiple'] ?? null) === true;
        $maxValuesAllowed = array_key_exists('max_values', self::rules($field, $settings));

        if ($enablesMultiple && $maxValuesAllowed && ! array_key_exists('max_values', $settings) && (int) self::values($field)['max_values'] < 2) {
            $settings['max_values'] = 2;
        }

        return $settings;
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        $maxValuesRange = 'max_values must be between '.self::MIN_MAX_VALUES.' and '.self::MAX_MAX_VALUES.'.';

        return [
            'settings.currency_code.in' => 'currency_code must be an uppercase ISO 4217 code the panel offers, such as USD, EUR or JPY.',
            'settings.display_type.in' => 'display_type must be '.Arr::join(self::CURRENCY_DISPLAY_TYPES, ', ', ' or ').'.',
            'settings.decimal_places.in' => 'decimal_places must be '.Arr::join(self::CURRENCY_DECIMAL_PLACES, ', ', ' or ').'.',
            'settings.max_values.min' => $maxValuesRange,
            'settings.max_values.max' => $maxValuesRange,
            'settings.'.AutofillSetting::KEY.'.mode.in' => AutofillSetting::KEY.'.mode must be :values.',
            'settings.'.AutofillSetting::KEY.'.field.in' => AutofillSetting::KEY.'.field must be a field this attribute type can hold: :values.',
        ];
    }

    /**
     * @param  array<string, mixed>  $settings
     * @param  array<string, array<int, mixed>>  $rules
     * @return array<string, mixed>
     */
    public static function cast(array $settings, array $rules): array
    {
        foreach ($settings as $key => $value) {
            $settings[$key] = match (true) {
                in_array('boolean', $rules[$key] ?? [], true) => (bool) $value,
                in_array('integer', $rules[$key] ?? [], true) => (int) $value,
                default => $value,
            };
        }

        return $settings;
    }

    public static function label(string $key): string
    {
        $translationKey = self::LABEL_KEYS[$key] ?? null;

        return $translationKey === null ? Str::headline($key) : (string) __($translationKey);
    }

    public static function displayValue(string $key, mixed $value): string
    {
        return match (true) {
            $key === AutofillSetting::KEY => AutofillSetting::fromAdditional([$key => $value])->describe(),
            is_bool($value) => $value ? (string) __('Yes') : (string) __('No'),
            $value === null || $value === '' => (string) __('None'),
            $key === 'display_type' && $value === 'symbol' => (string) __('Symbol'),
            $key === 'display_type' && $value === 'code' => (string) __('Code'),
            default => (string) $value,
        };
    }

    /**
     * @return array<string, mixed>
     */
    public static function values(CustomAttribute $field): array
    {
        return [
            ...Arr::except($field->settings->toArray(), ['encrypted', 'additional']),
            ...self::typeValues($field),
            AutofillSetting::KEY => AutofillSetting::fromAdditional($field->settings->additional)->stored(),
        ];
    }

    // The settings form pins every type setting on a new field and derives the decimals
    // from the currency, so a JPY field starts at 0 decimals rather than USD's 2.
    /**
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    public static function withTypeDefaults(string $type, array $settings): array
    {
        return [...$settings, ...self::resolvedTypeValues($type, $settings)];
    }

    /**
     * @return array<string, mixed>
     */
    private static function typeValues(CustomAttribute $field): array
    {
        return self::resolvedTypeValues($field->type, $field->settings->additional);
    }

    /**
     * @param  array<string, mixed>  $additional
     * @return array<string, mixed>
     */
    private static function resolvedTypeValues(string $type, array $additional): array
    {
        $class = CustomAttributesType::getFieldType($type)?->settingsDataClass;

        if ($class === null || ! class_exists($class) || ! method_exists($class, 'fromAdditional')) {
            return [];
        }

        return $class::fromAdditional($additional)->toArray();
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private static function typeRules(?FieldTypeData $type): array
    {
        return match ($type?->settingsDataClass) {
            CurrencyFieldSettingsData::class => [
                'currency_code' => ['string', Rule::in(array_keys(CurrencyProvider::getOptions()))],
                'display_type' => ['string', Rule::in(self::CURRENCY_DISPLAY_TYPES)],
                'decimal_places' => ['integer', Rule::in(self::CURRENCY_DECIMAL_PLACES)],
            ],
            default => [],
        };
    }
}

<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Forms\PhoneInput;

use Closure;
use Filament\Forms\Components\Concerns\HasNestedRecursiveValidationRules;
use Filament\Forms\Components\Concerns\HasPlaceholder;
use Filament\Forms\Components\Contracts\HasNestedRecursiveValidationRules as HasNestedRecursiveValidationRulesContract;
use Filament\Forms\Components\Field;
use Filament\Support\Components\Attributes\ExposedLivewireMethod;
use Filament\Support\Concerns\HasExtraAlpineAttributes;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Renderless;
use Relaticle\CustomAttributes\Services\Phone\CountryPhoneService;

/**
 * A custom Filament form field for phone numbers with country selector.
 *
 * Supports single or multiple phone numbers with country code selection.
 * Stores values in E.164 format (e.g., +14155551234).
 */
final class PhoneInputComponent extends Field implements HasNestedRecursiveValidationRulesContract
{
    use HasExtraAlpineAttributes;
    use HasNestedRecursiveValidationRules;
    use HasPlaceholder;

    protected string $view = 'custom-attributes::forms.phone-input';

    protected bool|Closure $isInline = false;

    public function inline(bool|Closure $condition = true): static
    {
        $this->isInline = $condition;

        return $this;
    }

    public function isInline(): bool
    {
        return (bool) $this->evaluate($this->isInline);
    }

    private bool|Closure $allowMultiple = false;

    private int|Closure $maxValues = 1;

    private string|Closure|null $defaultCountry = null;

    private string|Closure|null $addLabel = null;

    private string|Closure|null $emptyStateLabel = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->default([]);

        // Keys are kept so Filament maps each validated number back onto the row it came from.
        $this->mutateStateForValidationUsing(function (mixed $state): array {
            if (! is_array($state)) {
                return [];
            }

            $service = resolve(CountryPhoneService::class);
            $defaultCountry = $this->getDefaultCountry();

            return array_filter(
                array_map(function (mixed $entry) use ($service, $defaultCountry): ?string {
                    if (! is_array($entry)) {
                        return is_string($entry) ? $entry : null;
                    }

                    $country = $entry['country'] ?? $defaultCountry;
                    $number = $entry['number'] ?? '';

                    if (blank($number)) {
                        return null;
                    }

                    return $service->formatToE164($country, $number);
                }, $state),
                filled(...)
            );
        });

        $this->dehydrateStateUsing(function (PhoneInputComponent $component, mixed $state): array {
            if (! is_array($state)) {
                return [];
            }

            $service = resolve(CountryPhoneService::class);
            $defaultCountry = $component->getDefaultCountry();

            // Convert {country, number} objects back to E.164 strings
            return array_values(array_filter(
                array_map(
                    function (mixed $entry) use ($service, $defaultCountry): ?string {
                        // Handle string E.164 values (already formatted)
                        if (is_string($entry)) {
                            return filled($entry) ? $entry : null;
                        }

                        if (! is_array($entry)) {
                            return null;
                        }

                        $country = $entry['country'] ?? $defaultCountry;
                        $number = $entry['number'] ?? '';

                        if (blank($number)) {
                            return null;
                        }

                        return $service->formatToE164($country, $number);
                    },
                    $state
                ),
                filled(...)
            ));
        });
    }

    public function allowMultiple(bool|Closure $allow = true): static
    {
        $this->allowMultiple = $allow;

        return $this;
    }

    public function getAllowMultiple(): bool
    {
        return $this->evaluate($this->allowMultiple);
    }

    public function maxValues(int|Closure $max): static
    {
        $this->maxValues = $max;

        return $this;
    }

    public function getMaxValues(): int
    {
        return $this->evaluate($this->maxValues);
    }

    public function defaultCountry(string|Closure|null $country): static
    {
        $this->defaultCountry = $country;

        return $this;
    }

    public function getDefaultCountry(): string
    {
        $country = $this->evaluate($this->defaultCountry);

        if (filled($country)) {
            return $country;
        }

        return resolve(CountryPhoneService::class)->detectCountryFromLocale();
    }

    public function addLabel(string|Closure|null $label): static
    {
        $this->addLabel = $label;

        return $this;
    }

    public function getAddLabel(): string
    {
        return $this->evaluate($this->addLabel) ?? __('custom-attributes::custom-attributes.phone.add_label');
    }

    public function emptyStateLabel(string|Closure|null $label): static
    {
        $this->emptyStateLabel = $label;

        return $this;
    }

    public function getEmptyStateLabel(): string
    {
        return $this->evaluate($this->emptyStateLabel) ?? $this->getPlaceholder() ?? __('custom-attributes::custom-attributes.phone.empty_state_label');
    }

    /**
     * Get country options with short codes for selected display.
     *
     * @return array<string, string>
     */
    public function getCountryOptions(): array
    {
        return resolve(CountryPhoneService::class)->getCountryOptions();
    }

    /**
     * Get country options with full names for dropdown list.
     *
     * @return array<string, string>
     */
    public function getCountryOptionsWithNames(): array
    {
        return resolve(CountryPhoneService::class)->getCountryOptionsWithNames();
    }

    #[ExposedLivewireMethod]
    #[Renderless]
    public function validateNewEntry(string $country, string $number): ?string
    {
        return Validator::make(
            ['value' => resolve(CountryPhoneService::class)->formatToE164($country, trim($number))],
            ['value' => $this->getNestedRecursiveValidationRules()],
            attributes: ['value' => $this->getValidationAttribute()],
        )->errors()->first('value') ?: null;
    }
}

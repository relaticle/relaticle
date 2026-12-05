<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Base;

use Carbon\CarbonInterface;
use Filament\Forms\Components\Field;
use Filament\Schemas\Components\Text;
use Relaticle\CustomAttributes\Contracts\FormComponentInterface;
use Relaticle\CustomAttributes\Enums\CustomFieldsFeature;
use Relaticle\CustomAttributes\Enums\DescriptionPosition;
use Relaticle\CustomAttributes\FeatureSystem\FeatureManager;
use Relaticle\CustomAttributes\Models\CustomField;
use Relaticle\CustomAttributes\Services\ValidationService;

/**
 * Abstract base class for form field components.
 *
 * Eliminates duplication across 18+ component classes by providing
 * common structure and delegating to FieldConfigurator for shared logic.
 *
 * Each concrete component only needs to implement createField() to specify
 * the Filament component type and its basic configuration.
 */
abstract readonly class AbstractFormComponent implements FormComponentInterface
{
    public function __construct(
        protected ValidationService $validationService,
    ) {}

    public function make(CustomField $customField): Field
    {
        return $this->configure($this->create($customField), $customField);
    }

    protected function configure(Field $field, CustomField $customField): Field
    {
        return $field
            ->name($customField->getFieldName())
            ->label($customField->name)
            ->when(
                FeatureManager::isEnabled(CustomFieldsFeature::FIELD_DESCRIPTION) &&
                filled($customField->settings->description),
                function (Field $field) use ($customField): Field {
                    $description = $customField->settings->description;
                    $position = $customField->settings->descriptionPosition;

                    if (FeatureManager::isEnabled(CustomFieldsFeature::FIELD_DESCRIPTION_POSITION) &&
                        $position === DescriptionPosition::ABOVE) {
                        return $field->aboveContent(fn (): Text => Text::make($description));
                    }

                    return $field->helperText($description);
                }
            )
            ->afterStateHydrated(
                fn (mixed $component, mixed $state, mixed $record): mixed => $component->state(
                    $this->transformHydratedValue(
                        $this->getFieldValue($customField, $state, $record),
                        $customField
                    )
                )
            )
            ->rules(fn (Field $component): array => $this->validationService->getValueValidationRules($customField, $component->getRecord()?->getKey()))
            ->columnSpan(12);
    }

    private function getFieldValue(
        CustomField $customField,
        mixed $state,
        mixed $record
    ): mixed {
        $recordValue = $record?->getCustomFieldValue($customField);

        if ($recordValue !== null) {
            $value = $recordValue;
        } elseif ($state !== null) {
            $value = $state;
        } else {
            $value = $customField->isMultiChoiceField() ? [] : null;
        }

        if ($value instanceof CarbonInterface) {
            return $value->format($customField->isDateField() ? 'Y-m-d' : 'Y-m-d H:i:s');
        }

        return $value;
    }

    /**
     * Transform the hydrated value before setting component state.
     *
     * Override this method in subclasses to transform stored values
     * into the format expected by the component (e.g., E.164 to objects).
     */
    protected function transformHydratedValue(mixed $value, CustomField $customField): mixed
    {
        return $value;
    }

    /**
     * Apply settings dynamically to any Filament component
     */
    protected function applySettingsToComponent(Field $component, array $settings): Field
    {
        foreach ($settings as $method => $value) {
            if ($value === null) {
                continue;
            }

            if (! method_exists($component, $method)) {
                continue;
            }

            // For boolean methods, only call if true
            if (is_bool($value) && ! $value) {
                continue;
            }

            $component->$method($value);
        }

        return $component;
    }

    /**
     * Get options from custom field's configured options.
     *
     * @return array<int|string, string>
     */
    protected function getCustomFieldOptions(CustomField $customField): array
    {
        return $customField->options->pluck('name', 'id')->all();
    }

    /**
     * Whether an option-backed select should render a search box.
     *
     * Filtering for static options happens client-side, so this is a readability
     * choice rather than a performance one. A threshold of 0 always shows the box,
     * which is the pre-3.8 behavior.
     *
     * @param  array<int|string, string>  $options
     */
    protected function shouldBeSearchable(array $options): bool
    {
        $threshold = (int) config('custom-fields.selects.searchable_threshold', 10);

        if ($threshold <= 0) {
            return true;
        }

        return count($options) > $threshold;
    }

    /**
     * Create the specific Filament field component.
     *
     * Concrete implementations should create the appropriate Filament component
     * (TextInput, Select, etc.) with field-specific configuration.
     *
     * Made public to allow composition patterns (like MultiSelectComponent).
     */
    abstract public function create(CustomField $customField): Field;
}

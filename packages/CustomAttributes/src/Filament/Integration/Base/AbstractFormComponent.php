<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Base;

use Carbon\CarbonInterface;
use Filament\Forms\Components\Field;
use Relaticle\CustomAttributes\Contracts\FormComponentInterface;
use Relaticle\CustomAttributes\Models\CustomAttribute;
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

    public function make(CustomAttribute $customAttribute): Field
    {
        return $this->configure($this->create($customAttribute), $customAttribute);
    }

    protected function configure(Field $field, CustomAttribute $customAttribute): Field
    {
        return $field
            ->name($customAttribute->getFieldName())
            ->label($customAttribute->name)
            ->disabled($customAttribute->settings->read_only)
            ->afterStateHydrated(
                fn (mixed $component, mixed $state, mixed $record): mixed => $component->state(
                    $this->transformHydratedValue(
                        $this->getFieldValue($customAttribute, $state, $record),
                        $customAttribute
                    )
                )
            )
            ->rules(fn (Field $component): array => $this->validationService->getValueValidationRules($customAttribute, $component->getRecord()?->getKey()));
    }

    private function getFieldValue(
        CustomAttribute $customAttribute,
        mixed $state,
        mixed $record
    ): mixed {
        $recordValue = $record?->getCustomAttributeValue($customAttribute);

        if ($recordValue !== null) {
            $value = $recordValue;
        } elseif ($state !== null) {
            $value = $state;
        } else {
            $value = $customAttribute->isMultiChoiceField() ? [] : null;
        }

        if ($value instanceof CarbonInterface) {
            return $value->format($customAttribute->isDateField() ? 'Y-m-d' : 'Y-m-d H:i:s');
        }

        return $value;
    }

    /**
     * Transform the hydrated value before setting component state.
     *
     * Override this method in subclasses to transform stored values
     * into the format expected by the component (e.g., E.164 to objects).
     */
    protected function transformHydratedValue(mixed $value, CustomAttribute $customAttribute): mixed
    {
        return $value;
    }

    /**
     * Get options from custom attribute's configured options.
     *
     * @return array<int|string, string>
     */
    protected function getCustomAttributeOptions(CustomAttribute $customAttribute): array
    {
        return $customAttribute->options->pluck('name', 'id')->all();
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
        $threshold = (int) config('custom-attributes.selects.searchable_threshold', 10);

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
    abstract public function create(CustomAttribute $customAttribute): Field;
}

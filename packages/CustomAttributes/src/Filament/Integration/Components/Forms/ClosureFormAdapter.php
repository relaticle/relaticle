<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Forms;

use Closure;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractFormComponent;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Forms\ConfiguresColorOptions;
use Relaticle\CustomAttributes\Models\CustomAttribute;
use Relaticle\CustomAttributes\Services\ValidationService;

/**
 * Simple adapter that allows Closures to benefit from AbstractFormComponent's
 * full feature set (validation, state management, etc.) while
 * maintaining user configuration priority.
 *
 * This adapter extends AbstractFormComponent and simply implements the create()
 * method to call the user's Closure, then lets AbstractFormComponent handle
 * all the complex configuration logic.
 */
final readonly class ClosureFormAdapter extends AbstractFormComponent
{
    use ConfiguresColorOptions;

    public function __construct(
        private Closure $closure,
        ValidationService $validationService,
    ) {
        parent::__construct($validationService);
    }

    /**
     * Implementation of AbstractFormComponent's create() method.
     * Calls the user's Closure and automatically applies built-in features.
     */
    public function create(CustomAttribute $customAttribute): Field
    {
        $field = ($this->closure)($customAttribute);

        // Apply built-in features automatically for choice fields
        if ($customAttribute->isChoiceField() && ! $customAttribute->typeData->withoutUserOptions) {
            $field = $this->applyUserDefinedOptions($field, $customAttribute);
        }

        // Apply color options if enabled
        if ($this->hasColorOptionsEnabled($customAttribute)) {
            return $this->applyColorOptions($field, $customAttribute);
        }

        return $field;
    }

    /**
     * Apply user-defined options to choice fields automatically.
     */
    private function applyUserDefinedOptions(Field $field, CustomAttribute $customAttribute): Field
    {
        if (method_exists($field, 'options')) {
            // Only apply if field doesn't already have options configured
            $existingOptions = method_exists($field, 'getOptions') ? $field->getOptions() : null;
            if (blank($existingOptions)) {
                $options = $this->getCustomAttributeOptions($customAttribute);
                $field->options($options);
            }
        }

        return $field;
    }

    /**
     * Apply color options based on field type.
     */
    private function applyColorOptions(Field $field, CustomAttribute $customAttribute): Field
    {
        if (method_exists($field, 'options') && $field instanceof Select) {
            $coloredOptions = $this->getSelectColoredOptions($customAttribute);

            return $field
                ->native(false)
                ->allowHtml()
                ->options($coloredOptions);
        }

        return $field;
    }
}

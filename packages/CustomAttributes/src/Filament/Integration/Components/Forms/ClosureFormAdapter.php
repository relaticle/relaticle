<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Forms;

use Closure;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractFormComponent;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Forms\ConfiguresColorOptions;
use Relaticle\CustomAttributes\Models\CustomField;
use Relaticle\CustomAttributes\Services\ValidationService;
use Relaticle\CustomAttributes\Services\Visibility\CoreVisibilityLogicService;
use Relaticle\CustomAttributes\Services\Visibility\FrontendVisibilityService;

/**
 * Simple adapter that allows Closures to benefit from AbstractFormComponent's
 * full feature set (validation, visibility, state management, etc.) while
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
        CoreVisibilityLogicService $coreVisibilityLogic,
        FrontendVisibilityService $frontendVisibilityService
    ) {
        parent::__construct($validationService, $coreVisibilityLogic, $frontendVisibilityService);
    }

    /**
     * Implementation of AbstractFormComponent's create() method.
     * Calls the user's Closure and automatically applies built-in features.
     */
    public function create(CustomField $customField): Field
    {
        $field = ($this->closure)($customField);

        // Apply built-in features automatically for choice fields
        if ($customField->isChoiceField() && ! $customField->typeData->withoutUserOptions) {
            $field = $this->applyUserDefinedOptions($field, $customField);
        }

        // Apply color options if enabled
        if ($this->hasColorOptionsEnabled($customField)) {
            return $this->applyColorOptions($field, $customField);
        }

        return $field;
    }

    /**
     * Apply user-defined options to choice fields automatically.
     */
    private function applyUserDefinedOptions(Field $field, CustomField $customField): Field
    {
        if (method_exists($field, 'options')) {
            // Only apply if field doesn't already have options configured
            $existingOptions = method_exists($field, 'getOptions') ? $field->getOptions() : null;
            if (blank($existingOptions)) {
                $options = $this->getCustomFieldOptions($customField);
                $field->options($options);
            }
        }

        return $field;
    }

    /**
     * Apply color options based on field type.
     */
    private function applyColorOptions(Field $field, CustomField $customField): Field
    {
        if (method_exists($field, 'options') && $field instanceof Select) {
            $coloredOptions = $this->getSelectColoredOptions($customField);

            return $field
                ->native(false)
                ->allowHtml()
                ->options($coloredOptions);
        }

        return $field;
    }
}

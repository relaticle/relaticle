<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Factories;

use Closure;
use Filament\Forms\Components\Field;
use Illuminate\Contracts\Container\BindingResolutionException;
use Relaticle\CustomAttributes\Contracts\FormComponentInterface;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\ClosureFormAdapter;
use Relaticle\CustomAttributes\Models\CustomField;

/**
 * @extends AbstractComponentFactory<FormComponentInterface, Field>
 */
final class FieldComponentFactory extends AbstractComponentFactory
{
    /**
     * @throws BindingResolutionException
     */
    public function create(CustomField $customField): Field
    {
        $formComponentDefinition = $customField->typeData->formComponent;

        $component = $formComponentDefinition instanceof Closure
            ? $this->container->make(ClosureFormAdapter::class, ['closure' => $formComponentDefinition])
            : $this->createComponent($customField, 'form_component', FormComponentInterface::class);

        return $component->make($customField);
    }
}

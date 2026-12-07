<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Factories;

use Closure;
use Filament\Forms\Components\Field;
use Illuminate\Contracts\Container\BindingResolutionException;
use Relaticle\CustomAttributes\Contracts\FormComponentInterface;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\ClosureFormAdapter;
use Relaticle\CustomAttributes\Models\CustomAttribute;

/**
 * @extends AbstractComponentFactory<FormComponentInterface, Field>
 */
final class FieldComponentFactory extends AbstractComponentFactory
{
    /**
     * @throws BindingResolutionException
     */
    public function create(CustomAttribute $customAttribute): Field
    {
        $formComponentDefinition = $customAttribute->typeData->formComponent;

        $component = $formComponentDefinition instanceof Closure
            ? $this->container->make(ClosureFormAdapter::class, ['closure' => $formComponentDefinition])
            : $this->createComponent($customAttribute, 'form_component', FormComponentInterface::class);

        return $component->make($customAttribute);
    }
}

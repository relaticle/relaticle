<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Factories;

use Closure;
use Filament\Tables\Filters\BaseFilter;
use Illuminate\Contracts\Container\BindingResolutionException;
use InvalidArgumentException;
use Relaticle\CustomAttributes\Models\CustomField;

final class FieldFilterFactory
{
    /**
     * @throws BindingResolutionException
     */
    public function create(CustomField $customField): BaseFilter
    {
        $tableFilterDefinition = $customField->typeData->tableFilter;

        if ($tableFilterDefinition === null) {
            throw new InvalidArgumentException(sprintf("Field type '%s' does not support table filters.", $customField->type));
        }

        // Handle inline component (Closure)
        if ($tableFilterDefinition instanceof Closure) {
            return $tableFilterDefinition($customField);
        }

        // Handle traditional component class
        $component = resolve($tableFilterDefinition);

        return $component->make($customField);
    }
}

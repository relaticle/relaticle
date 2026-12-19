<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Factories;

use Closure;
use Filament\Tables\Columns\Column;
use InvalidArgumentException;
use Relaticle\CustomAttributes\Enums\CustomAttributesFeature;
use Relaticle\CustomAttributes\FeatureSystem\FeatureManager;
use Relaticle\CustomAttributes\Filament\Integration\Support\SourceMark;
use Relaticle\CustomAttributes\Filament\Integration\Support\ValueMenuTarget;
use Relaticle\CustomAttributes\Models\CustomAttribute;

final class FieldColumnFactory
{
    public function create(CustomAttribute $customAttribute): Column
    {
        $tableColumnDefinition = $customAttribute->typeData->tableColumn;

        if ($tableColumnDefinition === null) {
            throw new InvalidArgumentException(sprintf("Field type '%s' does not support table columns.", $customAttribute->type));
        }

        // Handle inline component (Closure)
        if ($tableColumnDefinition instanceof Closure) {
            $column = $tableColumnDefinition($customAttribute);
        } else {
            // Handle traditional component class
            $component = resolve($tableColumnDefinition);
            $column = $component->make($customAttribute);
        }

        return $column
            ->toggleable(FeatureManager::isEnabled(CustomAttributesFeature::UI_TOGGLEABLE_COLUMNS))
            ->placeholder('')
            ->extraAttributes(static fn (mixed $record, mixed $livewire): array => [
                ...SourceMark::cellAttributes($record, $customAttribute),
                ...ValueMenuTarget::attributes($record, $customAttribute, $livewire),
            ], merge: true);
    }
}

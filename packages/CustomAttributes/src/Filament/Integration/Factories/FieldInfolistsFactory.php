<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Factories;

use Closure;
use Filament\Infolists\Components\Entry;
use InvalidArgumentException;
use Relaticle\CustomAttributes\Filament\Integration\Support\ValueMenuTarget;
use Relaticle\CustomAttributes\Models\CustomAttribute;

final class FieldInfolistsFactory
{
    public function create(CustomAttribute $customAttribute): Entry
    {
        $infolistEntryDefinition = $customAttribute->typeData->infolistEntry;

        if ($infolistEntryDefinition === null) {
            throw new InvalidArgumentException(sprintf("Field type '%s' does not support infolist entries.", $customAttribute->type));
        }

        // Handle inline component (Closure)
        if ($infolistEntryDefinition instanceof Closure) {
            $entry = $infolistEntryDefinition($customAttribute);
        } else {
            // Handle traditional component class
            $component = resolve($infolistEntryDefinition);
            $entry = $component->make($customAttribute);
        }

        return $entry
            ->inlineLabel(false)
            ->extraAttributes(static fn (mixed $record): array => ValueMenuTarget::attributes($record, $customAttribute), merge: true);
    }
}

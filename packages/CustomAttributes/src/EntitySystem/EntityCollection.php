<?php

// ABOUTME: Custom collection class for querying and filtering entity configurations
// ABOUTME: Provides specialized methods for finding entities by various criteria

declare(strict_types=1);

namespace Relaticle\CustomAttributes\EntitySystem;

use Illuminate\Support\Collection;
use Relaticle\CustomAttributes\Data\EntityConfigurationData;
use Relaticle\CustomAttributes\Enums\EntityFeature;

final class EntityCollection extends Collection
{
    /**
     * Find entity by model class or alias
     */
    public function findByClassOrAlias(string $classOrAlias): ?EntityConfigurationData
    {
        return $this->first(fn (EntityConfigurationData $entity): bool => $entity->getModelClass() === $classOrAlias
            || $entity->getAlias() === $classOrAlias);
    }

    /**
     * Get entities that support custom fields
     */
    public function withCustomFields(): static
    {
        return $this->filter(
            fn (EntityConfigurationData $entity): bool => $entity->hasFeature(EntityFeature::CUSTOM_FIELDS->value)
        );
    }

    /**
     * Get entities with custom fields that are globally managed (not scoped to a parent record)
     */
    public function globallyManaged(): static
    {
        return $this->withCustomFields()->withoutFeature(EntityFeature::SCOPED_MANAGEMENT->value);
    }

    /**
     * Get entities that can be used as lookup sources
     */
    public function asLookupSources(): static
    {
        return $this->filter(
            fn (EntityConfigurationData $entity): bool => $entity->hasFeature(EntityFeature::LOOKUP_SOURCE->value)
        );
    }

    /**
     * Get entities with a specific feature
     */
    public function withFeature(string $feature): static
    {
        return $this->filter(
            fn (EntityConfigurationData $entity): bool => $entity->hasFeature($feature)
        );
    }

    /**
     * Get entities without a specific feature
     */
    public function withoutFeature(string $feature): static
    {
        return $this->reject(
            fn (EntityConfigurationData $entity): bool => $entity->hasFeature($feature)
        );
    }

    /**
     * Sort by priority (ascending)
     */
    public function sortedByPriority(): static
    {
        return $this->sortBy(
            fn (EntityConfigurationData $entity): int => $entity->getPriority()
        )->values();
    }

    /**
     * Sort by label (alphabetically)
     */
    public function sortedByLabel(): static
    {
        return $this->sortBy(
            fn (EntityConfigurationData $entity): string => $entity->getLabelSingular()
        )->values();
    }

    /**
     * Get as options array for selects (alias => label)
     */
    public function toOptions(bool $usePlural = true): array
    {
        return $this->mapWithKeys(fn (EntityConfigurationData $entity): array => [
            $entity->getAlias() => $usePlural
                ? $entity->getLabelPlural()
                : $entity->getLabelSingular(),
        ])->toArray();
    }
}

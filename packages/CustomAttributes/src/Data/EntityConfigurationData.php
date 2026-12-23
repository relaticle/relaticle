<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Data;

use BackedEnum;
use Exception;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Support\Contracts\ScalableIcon;
use Filament\Support\Enums\IconSize;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use Relaticle\CustomAttributes\Enums\EntityFeature;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomAttributes;
use Spatie\LaravelData\Data;

final class EntityConfigurationData extends Data
{
    /**
     * @param  ?class-string  $resourceClass
     */
    public function __construct(
        public string $modelClass,
        public string $alias,
        public string $labelSingular,
        public string $labelPlural,
        public mixed $icon = 'lucide-file-text',
        public string $primaryAttribute = 'id',
        public array $searchAttributes = [],
        public ?string $resourceClass = null,
        public ?string $recordPage = 'view',
        public ?Collection $features = null,
        public int $priority = 999,
        public array $metadata = [],
        public ?AvatarConfiguration $avatarConfiguration = null,
    ) {
        $this->features ??= collect([
            EntityFeature::CUSTOM_ATTRIBUTES,
            EntityFeature::LOOKUP_SOURCE,
        ]);

        $this->validateConfiguration();
    }

    /**
     * Validate the configuration
     */
    private function validateConfiguration(): void
    {
        if (! class_exists($this->modelClass)) {
            throw new InvalidArgumentException(sprintf('Model class %s does not exist', $this->modelClass));
        }

        if (! is_subclass_of($this->modelClass, Model::class)) {
            throw new InvalidArgumentException(sprintf('Model class %s must extend ', $this->modelClass).Model::class);
        }

        if ($this->resourceClass && ! class_exists($this->resourceClass)) {
            throw new InvalidArgumentException(sprintf('Resource class %s does not exist', $this->resourceClass));
        }

        throw_if($this->alias === '' || $this->alias === '0', InvalidArgumentException::class, 'Entity alias cannot be empty');
    }

    /**
     * Check if an entity has a specific feature
     */
    public function hasFeature(string $feature): bool
    {
        $featureEnum = EntityFeature::tryFrom($feature);

        return $featureEnum && $this->features?->contains($featureEnum);
    }

    /**
     * Get a metadata value by key
     */
    public function getMetadataValue(string $key, mixed $default = null): mixed
    {
        return $this->metadata[$key] ?? $default;
    }

    // Interface implementation methods

    public function getModelClass(): string
    {
        return $this->modelClass;
    }

    public function getAlias(): string
    {
        return $this->alias;
    }

    // The entity cache outlives a locale, so a resource's labels are read on each call.
    public function getLabelSingular(): string
    {
        $resource = $this->resourceClass;

        return is_string($resource) && is_subclass_of($resource, Resource::class) ? $resource::getModelLabel() : $this->labelSingular;
    }

    public function getLabelPlural(): string
    {
        $resource = $this->resourceClass;

        return is_string($resource) && is_subclass_of($resource, Resource::class) ? $resource::getBreadcrumb() : $this->labelPlural;
    }

    // The plural label is a heading, so a name read mid-sentence comes from the host resource's
    // model labels, which each locale writes for sentence use.
    public function getSentenceLabel(bool $plural = false): string
    {
        $resource = $this->resourceClass;

        if (! is_string($resource) || ! is_subclass_of($resource, Resource::class)) {
            return $plural ? $this->labelPlural : $this->labelSingular;
        }

        return $plural ? $resource::getPluralModelLabel() : $resource::getModelLabel();
    }

    public function getIcon(): string
    {
        return once(function (): string {
            $icon = $this->icon;

            if ($icon instanceof ScalableIcon) {
                return $icon->getIconForSize(IconSize::Medium);
            }

            if ($icon instanceof BackedEnum) {
                return $icon->value;
            }

            // If icon is already set to something other than default, return it
            if (is_string($icon) && $icon !== 'lucide-file-text') {
                return $icon;
            }

            // Lazily resolve icon from Filament resource
            $resolvedIcon = $this->resolveIconFromFilamentResource();
            if ($resolvedIcon !== null) {
                return $resolvedIcon;
            }

            return 'lucide-file-text';
        });
    }

    /**
     * Try to find and get icon from the Filament resource for this model
     */
    private function resolveIconFromFilamentResource(): ?string
    {
        try {
            $resources = Filament::getResources();
        } catch (Exception) {
            return null;
        }

        foreach ($resources as $resourceClass) {
            try {
                if (! class_exists($resourceClass)) {
                    continue;
                }

                if (! is_subclass_of($resourceClass, Resource::class)) {
                    continue;
                }

                if ($resourceClass::getModel() !== $this->modelClass) {
                    continue;
                }

                $icon = $resourceClass::getNavigationIcon();

                if ($icon instanceof ScalableIcon) {
                    return $icon->getIconForSize(IconSize::Medium);
                }

                if ($icon instanceof BackedEnum) {
                    return $icon->value;
                }

                return is_string($icon) ? $icon : null;
            } catch (Exception) {
                continue;
            }
        }

        return null;
    }

    public function getPrimaryAttribute(): string
    {
        return $this->primaryAttribute;
    }

    public function getSearchAttributes(): array
    {
        return $this->searchAttributes;
    }

    /** @return class-string|null */
    public function getResourceClass(): ?string
    {
        return $this->resourceClass;
    }

    public function getRecordPage(): ?string
    {
        return $this->recordPage;
    }

    public function getScopes(): array
    {
        return [];
    }

    public function getFeatures(): array
    {
        return $this->features?->map(fn (EntityFeature $f): string => $f->value)->all() ?? [];
    }

    public function getPriority(): int
    {
        return $this->priority;
    }

    public function getMetadata(): array
    {
        return $this->metadata;
    }

    public function getAvatarConfiguration(): ?AvatarConfiguration
    {
        return $this->avatarConfiguration;
    }

    /**
     * Create a new model instance
     */
    public function createModelInstance(): Model
    {
        $modelClass = $this->modelClass;

        return new $modelClass;
    }

    /**
     * Get a query builder for this entity
     */
    public function newQuery(): Builder
    {
        return $this->createModelInstance()->newQuery();
    }

    /**
     * Create instance from a Filament Resource
     */
    public static function fromResource(string $resourceClass): self
    {
        if (! class_exists($resourceClass)) {
            throw new InvalidArgumentException(sprintf('Resource class %s does not exist', $resourceClass));
        }

        $resource = resolve($resourceClass);
        $modelClass = $resource::getModel();

        if (! class_exists($modelClass)) {
            throw new InvalidArgumentException(sprintf('Model class %s does not exist', $modelClass));
        }

        $model = new $modelClass;

        $features = [EntityFeature::LOOKUP_SOURCE];
        if (in_array(HasCustomAttributes::class, class_implements($modelClass), true)) {
            $features[] = EntityFeature::CUSTOM_ATTRIBUTES;
        }

        $globalSearchAttributes = method_exists($resource, 'getGloballySearchableAttributes')
            ? $resource::getGloballySearchableAttributes()
            : [];

        return new self(
            modelClass: $modelClass,
            alias: $model->getMorphClass(),
            labelSingular: $resource::getModelLabel(),
            labelPlural: $resource::getBreadcrumb() ?? $resource::getPluralModelLabel() ?? $resource::getModelLabel().'s',
            icon: $resource::getNavigationIcon() ?? 'lucide-file-text',
            primaryAttribute: method_exists($resource, 'getRecordTitleAttribute')
                ? ($resource::getRecordTitleAttribute() ?? $model->getKeyName())
                : $model->getKeyName(),
            searchAttributes: $globalSearchAttributes,
            resourceClass: $resourceClass,
            features: collect($features),
            priority: $resource::getNavigationSort() ?? 999,
            metadata: [
                'navigation_group' => method_exists($resource, 'getNavigationGroup')
                    ? $resource::getNavigationGroup()
                    : null,
            ],
        );
    }

    /**
     * Recreate object from var_export() for Laravel config:cache
     * Uses direct constructor instead of ::from() to avoid Laravel Data config dependency
     */
    public static function __set_state(array $properties): self
    {
        return new self(
            modelClass: $properties['modelClass'],
            alias: $properties['alias'],
            labelSingular: $properties['labelSingular'],
            labelPlural: $properties['labelPlural'],
            icon: $properties['icon'] ?? 'lucide-file-text',
            primaryAttribute: $properties['primaryAttribute'] ?? 'id',
            searchAttributes: $properties['searchAttributes'] ?? [],
            resourceClass: $properties['resourceClass'] ?? null,
            recordPage: $properties['recordPage'] ?? 'view',
            features: $properties['features'] ?? collect(),
            priority: $properties['priority'] ?? 999,
            metadata: $properties['metadata'] ?? [],
            avatarConfiguration: $properties['avatarConfiguration'] ?? null,
        );
    }
}

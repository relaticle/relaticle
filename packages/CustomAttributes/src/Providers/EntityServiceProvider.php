<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Providers;

use Illuminate\Support\ServiceProvider;
use Relaticle\CustomAttributes\Contracts\EntityConfigurationInterface;
use Relaticle\CustomAttributes\Contracts\EntityManagerInterface;
use Relaticle\CustomAttributes\Data\EntityConfigurationData;
use Relaticle\CustomAttributes\EntitySystem\EntityManager;
use Relaticle\CustomAttributes\Enums\EntityFeature;

final class EntityServiceProvider extends ServiceProvider
{
    /**
     * Register services
     */
    public function register(): void
    {
        // Register EntityManager as singleton
        $this->app->singleton(EntityManagerInterface::class, EntityManager::class);
        $this->app->singleton(function (mixed $app): EntityManager {
            $config = $this->getEntityConfig();

            return new EntityManager(
                cacheEnabled: $config['cache_entities'] ?? true,
                cacheTtl: $config['cache_ttl'] ?? 3600,
            );
        });

        // Configure discovery and entities when manager is resolved
        $this->app->resolving(EntityManager::class, function (EntityManager $manager): void {
            $this->configureEntityManager($manager);
        });
    }

    /**
     * Bootstrap services
     */
    public function boot(): void
    {
        // Entity manager configuration happens in register() via resolving callback
    }

    /**
     * Configure the EntityManager with discovery and registered entities
     */
    private function configureEntityManager(EntityManager $manager): void
    {
        $this->configureDiscovery($manager);
        $this->registerEntities($manager);
        $this->registerFilters($manager);
    }

    /**
     * Configure entity discovery
     */
    private function configureDiscovery(EntityManager $manager): void
    {
        $config = $this->getEntityConfig();

        if ($config['auto_discover_entities'] ?? true) {
            $paths = $config['entity_discovery_paths'] ?? [app_path('Models')];
            $manager->enableDiscovery($paths);
        }
    }

    /**
     * Register entities from configuration
     */
    private function registerEntities(EntityManager $manager): void
    {
        $config = $this->getEntityConfig();
        $entities = $config['entities'] ?? [];

        if (blank($entities)) {
            return;
        }

        $manager->register(function () use ($entities): array {
            $configurations = [];

            foreach ($entities as $alias => $config) {
                if (is_array($config)) {
                    if (! isset($config['alias']) && is_string($alias)) {
                        $config['alias'] = $alias;
                    }

                    // Convert features to collection of enums
                    if (isset($config['features']) && is_array($config['features'])) {
                        $config['features'] = collect($config['features'])->map(function (mixed $feature): EntityFeature {
                            if (is_string($feature)) {
                                return EntityFeature::from($feature);
                            }

                            return $feature;
                        });
                    }

                    $configurations[] = EntityConfigurationData::from($config);
                }
            }

            return $configurations;
        });
    }

    /**
     * Register entity filters
     */
    private function registerFilters(EntityManager $manager): void
    {
        $config = $this->getEntityConfig();
        $excludedModels = $config['excluded_models'] ?? [];

        if (blank($excludedModels)) {
            return;
        }

        $manager->resolving(fn (array $entities): array => array_filter($entities, fn (mixed $entity): bool => ! in_array($entity->getModelClass(), $excludedModels, true)));
    }

    /**
     * Get entity configuration from the builder
     */
    private function getEntityConfig(): array
    {
        $entityConfiguration = config('custom-attributes.entity_configuration');

        if ($entityConfiguration instanceof EntityConfigurationInterface) {
            return [
                'auto_discover_entities' => $entityConfiguration->getAutoDiscover(),
                'entity_discovery_paths' => $entityConfiguration->getDiscoveryPaths(),
                'entity_discovery_namespaces' => $entityConfiguration->getDiscoveryNamespaces(),
                'excluded_models' => $entityConfiguration->getExcludedModels(),
                'cache_entities' => $entityConfiguration->getCacheEnabled(),
                'cache_ttl' => $entityConfiguration->getCacheTtl(),
                'entities' => $entityConfiguration->getEntities(),
            ];
        }

        // Return sensible defaults if no configuration is provided
        return [
            'auto_discover_entities' => true,
            'entity_discovery_paths' => [app_path('Models')],
            'cache_entities' => true,
            'entities' => [],
            'excluded_models' => [],
        ];
    }
}

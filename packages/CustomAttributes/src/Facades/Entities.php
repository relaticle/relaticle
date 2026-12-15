<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Facades;

use Closure;
use Illuminate\Support\Facades\Facade;
use Relaticle\CustomAttributes\Data\EntityConfigurationData;
use Relaticle\CustomAttributes\EntitySystem\EntityCollection;
use Relaticle\CustomAttributes\EntitySystem\EntityManager;

/**
 * @method static EntityCollection getEntities()
 * @method static EntityConfigurationData|null getEntity(string $classOrAlias)
 * @method static bool hasEntity(string $classOrAlias)
 * @method static EntityManager register(array|Closure $entities)
 * @method static EntityManager enableDiscovery(array $paths = [])
 * @method static EntityManager disableDiscovery()
 * @method static EntityManager clearCache()
 * @method static EntityCollection getEntitiesWithFeature(string $feature)
 * @method static EntityManager resolving(Closure $callback)
 * @method static mixed withoutCache(Closure $callback)
 *
 * @see EntityManager
 */
final class Entities extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return EntityManager::class;
    }

    /**
     * Register entities with deferred execution
     */
    public static function register(array|Closure $entities): void
    {
        self::resolved(function (EntityManager $manager) use ($entities): void {
            $manager->register($entities);
        });
    }

    /**
     * Enable discovery with deferred execution
     */
    public static function discover(array $paths = []): void
    {
        self::resolved(function (EntityManager $manager) use ($paths): void {
            $manager->enableDiscovery($paths);
        });
    }

    /**
     * Get entities that support custom attributes
     */
    public static function withCustomAttributes(): EntityCollection
    {
        return self::getEntities()->withCustomAttributes();
    }

    /**
     * Get entities with custom attributes that are globally managed
     */
    public static function globallyManaged(): EntityCollection
    {
        return self::getEntities()->globallyManaged();
    }

    /**
     * Get entities that can be used as lookup sources
     */
    public static function asLookupSources(): EntityCollection
    {
        return self::getEntities()->asLookupSources();
    }

    /**
     * Get entities as options array
     */
    public static function getOptions(bool $onlyCustomAttributes = true, bool $usePlural = true, bool $onlyGloballyManaged = false): array
    {
        $entities = match (true) {
            $onlyGloballyManaged => self::globallyManaged(),
            $onlyCustomAttributes => self::withCustomAttributes(),
            default => self::getEntities(),
        };

        return $entities->sortedByLabel()->toOptions($usePlural);
    }

    /**
     * Get lookup options
     */
    public static function getLookupOptions(bool $usePlural = true): array
    {
        return self::asLookupSources()
            ->sortedByLabel()
            ->toOptions($usePlural);
    }
}

<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Support;

use ReflectionClass;
use ReflectionException;

final class Utils
{
    public static function getResourceCluster(): ?string
    {
        return config('custom-attributes.management.cluster');
    }

    public static function getResourceSlug(): string
    {
        return config('custom-attributes.management.slug', 'custom-attributes');
    }

    public static function getResourceNavigationSort(): ?int
    {
        return config('custom-attributes.management.navigation_sort', -1);
    }

    public static function isResourceNavigationGroupEnabled(): bool
    {
        return config('custom-attributes.management.navigation_group_enabled', true);
    }

    /**
     * Invoke a protected or private method on an object using reflection.
     *
     * @param  object  $object  The object instance
     * @param  string  $method  The method name to invoke
     * @param  array  $parameters  The parameters to pass to the method
     * @return mixed The method's return value
     *
     * @throws ReflectionException
     */
    public static function invokeMethodByReflection(object $object, string $method, array $parameters = []): mixed
    {
        $reflection = new ReflectionClass($object);
        $method = $reflection->getMethod($method);

        return $method->invokeArgs($object, $parameters);
    }
}

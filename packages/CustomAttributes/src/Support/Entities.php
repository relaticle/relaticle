<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Support;

use Relaticle\CustomAttributes\Data\EntityData;

/**
 * The record types the app lists in `custom-attributes.entities`.
 */
final readonly class Entities
{
    /**
     * @return list<EntityData>
     */
    public static function all(): array
    {
        /** @var list<EntityData> $entities */
        $entities = config()->array('custom-attributes.entities');

        return $entities;
    }

    public static function find(string $modelOrAlias): ?EntityData
    {
        return array_find(self::all(), static fn (EntityData $entity): bool => $entity->model === $modelOrAlias || $entity->alias() === $modelOrAlias);
    }

    /**
     * @return array<string, string> the heading of each record type by its alias, in the order of the names
     */
    public static function headings(): array
    {
        return collect(self::all())
            ->sortBy(static fn (EntityData $entity): string => $entity->singular())
            ->mapWithKeys(static fn (EntityData $entity): array => [$entity->alias() => $entity->heading()])
            ->all();
    }
}

<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Support;

use Illuminate\Database\Eloquent\Model;
use WeakMap;

/**
 * Stores custom attribute data during import process using WeakMap for automatic memory management.
 *
 * This class solves the problem of Filament trying to set custom_attributes_* as model attributes,
 * which causes SQL errors. WeakMap ensures automatic cleanup when models are garbage collected.
 */
final class ImportDataStorage
{
    /**
     * WeakMap storage for custom attribute data during import.
     * Automatically cleans up when model instances are garbage collected.
     *
     * @var WeakMap<Model, array<string, mixed>>|null
     */
    private static ?WeakMap $storage = null;

    /**
     * @return WeakMap<Model, array<string, mixed>>
     */
    private static function storage(): WeakMap
    {
        return self::$storage ??= new WeakMap;
    }

    /**
     * Store multiple custom attribute values at once.
     *
     * @param  Model  $record  The record being imported
     * @param  array<string, mixed>  $values  The values to store
     */
    public static function setMultiple(Model $record, array $values): void
    {
        $storage = self::storage();

        $storage[$record] = array_merge($storage[$record] ?? [], $values);
    }

    /**
     * Get and clear custom attribute data for a record.
     *
     * @param  Model  $record  The record being imported
     * @return array<string, mixed> The custom attribute data
     */
    public static function pull(Model $record): array
    {
        $storage = self::storage();

        $data = $storage[$record] ?? [];
        unset($storage[$record]);

        return $data;
    }
}

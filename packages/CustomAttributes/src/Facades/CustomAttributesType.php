<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Facades;

use Closure;
use Illuminate\Support\Facades\Facade;
use Relaticle\CustomAttributes\Collections\FieldTypeCollection;
use Relaticle\CustomAttributes\Contracts\FieldTypeDefinitionInterface;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldManager;

/**
 * @method static FieldTypeCollection toCollection()
 *
 * @see FieldManager
 */
final class CustomAttributesType extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return FieldManager::class;
    }

    /**
     * @param  array<int|string, class-string<FieldTypeDefinitionInterface>> | Closure  $fieldTypes
     */
    public static function register(array|Closure $fieldTypes): void
    {
        self::resolved(function (FieldManager $fieldTypeManager) use ($fieldTypes): void {
            $fieldTypeManager->register($fieldTypes);
        });
    }
}

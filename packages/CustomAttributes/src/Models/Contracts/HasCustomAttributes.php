<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Models\Contracts;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Relaticle\CustomAttributes\Models\CustomAttribute;
use Relaticle\CustomAttributes\Models\CustomAttributeValue;
use Relaticle\CustomAttributes\QueryBuilders\CustomAttributeQueryBuilder;

/**
 * Interface for models that have custom attributes.
 *
 * @phpstan-require-extends Model
 */
interface HasCustomAttributes
{
    /**
     * @return CustomAttributeQueryBuilder<CustomAttribute>
     */
    public function customAttributes(): CustomAttributeQueryBuilder;

    /**
     * @return MorphMany<CustomAttributeValue, Model>
     */
    public function customAttributeValues(): MorphMany;

    public function getCustomAttributeValue(CustomAttribute $customAttribute): mixed;

    public function saveCustomAttributeValue(CustomAttribute $customAttribute, mixed $value, ?Model $tenant = null): void;

    /**
     * @param  array<string, mixed>  $customAttributes
     */
    public function saveCustomAttributes(array $customAttributes, ?Model $tenant = null): void;

    public function lockForCustomAttributeWrite(): void;
}

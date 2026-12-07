<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Contracts;

use Relaticle\CustomAttributes\Data\FieldTypeData;
use Relaticle\CustomAttributes\FieldTypeSystem\BaseFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldSchema;

/**
 * Contract for defining custom attribute types that can be registered dynamically.
 *
 * @property-read FieldTypeData $data Field type configuration data with full type hints
 *
 * @phpstan-require-extends BaseFieldType
 */
interface FieldTypeDefinitionInterface
{
    /**
     * Configure the field type capabilities and behaviors.
     * This method provides a fluent API for defining all field type characteristics.
     */
    public function configure(): FieldSchema;
}

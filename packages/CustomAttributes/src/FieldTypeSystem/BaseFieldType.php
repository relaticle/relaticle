<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\FieldTypeSystem;

use InvalidArgumentException;
use Relaticle\CustomAttributes\Contracts\FieldTypeDefinitionInterface;
use Relaticle\CustomAttributes\Data\FieldTypeData;
use Relaticle\CustomAttributes\Models\CustomAttribute;

/**
 * @property-read FieldTypeData $data Field type configuration data with full type hints
 */
abstract class BaseFieldType implements FieldTypeDefinitionInterface
{
    private ?FieldTypeData $_data = null;

    abstract public function configure(): FieldSchema;

    /**
     * Normalize a value before storage and comparison.
     */
    public function setValue(string $value): string
    {
        return $value;
    }

    /**
     * Normalize a value for one field; a field setting may choose the form.
     */
    public function normalize(string $value, CustomAttribute $customAttribute): string
    {
        return $this->setValue($value);
    }

    /**
     * Every stored form that counts as the same value for one field.
     *
     * @return list<string>
     */
    public function equivalentValues(string $value, CustomAttribute $customAttribute): array
    {
        return [$this->normalize($value, $customAttribute)];
    }

    /**
     * Transform a stored value for display.
     */
    public function getValue(string $value): string
    {
        return $value;
    }

    public function getData(): FieldTypeData
    {
        if (! $this->_data instanceof FieldTypeData) {
            $this->_data = $this->configure()->data();
        }

        return $this->_data;
    }

    /**
     * Magic getter for clean property access: $fieldType->data
     */
    public function __get(string $property): mixed
    {
        if ($property === 'data') {
            return $this->getData();
        }

        throw new InvalidArgumentException(sprintf('Property %s does not exist', $property));
    }
}

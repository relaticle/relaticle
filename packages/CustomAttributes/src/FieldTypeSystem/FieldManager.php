<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\FieldTypeSystem;

use Closure;
use Filament\Support\Concerns\EvaluatesClosures;
use Relaticle\CustomAttributes\Collections\FieldTypeCollection;
use Relaticle\CustomAttributes\Contracts\FieldTypeDefinitionInterface;
use Relaticle\CustomAttributes\Data\FieldTypeData;
use Relaticle\CustomAttributes\FieldTypeSystem\Definitions\CheckboxFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\Definitions\CheckboxListFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\Definitions\ColorPickerFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\Definitions\CurrencyFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\Definitions\DateFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\Definitions\DateTimeFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\Definitions\EmailFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\Definitions\LinkFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\Definitions\MultiSelectFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\Definitions\NumberFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\Definitions\PhoneFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\Definitions\RadioFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\Definitions\RecordFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\Definitions\RelationshipFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\Definitions\RichEditorFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\Definitions\SelectFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\Definitions\StatusFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\Definitions\TagsInputFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\Definitions\TextareaFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\Definitions\TextFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\Definitions\ToggleButtonsFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\Definitions\ToggleFieldType;

final class FieldManager
{
    use EvaluatesClosures;

    const array DEFAULT_FIELD_TYPES = [
        TextFieldType::class,
        NumberFieldType::class,
        EmailFieldType::class,
        PhoneFieldType::class,
        LinkFieldType::class,
        TextareaFieldType::class,
        CheckboxFieldType::class,
        CheckboxListFieldType::class,
        RadioFieldType::class,
        RichEditorFieldType::class,
        TagsInputFieldType::class,
        ColorPickerFieldType::class,
        ToggleFieldType::class,
        ToggleButtonsFieldType::class,
        CurrencyFieldType::class,
        DateFieldType::class,
        DateTimeFieldType::class,
        SelectFieldType::class,
        StatusFieldType::class,
        MultiSelectFieldType::class,
        RecordFieldType::class,
        RelationshipFieldType::class,
    ];

    /**
     * @var array<int, array<int|string, class-string<FieldTypeDefinitionInterface>> | Closure>
     */
    private array $fieldTypes = [];

    /**
     * @var array<int, string>
     */
    private array $cachedFieldTypes;

    /**
     * @var array<string, FieldTypeDefinitionInterface>
     */
    private array $cachedInstances = [];

    /**
     * @var array<string, FieldTypeData>
     */
    private array $cachedData = [];

    private FieldTypeCollection $cachedCollection;

    /**
     * @param  array<int|string, class-string<FieldTypeDefinitionInterface>> | Closure  $fieldTypes
     */
    public function register(array|Closure $fieldTypes): static
    {
        $this->fieldTypes[] = $fieldTypes;

        return $this;
    }

    /**
     * @return array<int, string>
     */
    public function getFieldTypes(): array
    {
        if (isset($this->cachedFieldTypes)) {
            return $this->cachedFieldTypes;
        }

        array_unshift($this->fieldTypes, self::DEFAULT_FIELD_TYPES);

        $allFieldTypes = [];
        foreach ($this->fieldTypes as $fieldTypes) {
            $fieldTypes = $this->evaluate($fieldTypes);

            foreach ($fieldTypes as $fieldType) {
                $allFieldTypes[] = $fieldType;
            }
        }

        // Apply field type configuration restrictions
        $fieldTypeConfiguration = config('custom-attributes.field_type_configuration');

        if ($fieldTypeConfiguration instanceof FieldTypeConfigurator) {
            // Filter field types based on configuration
            $allFieldTypes = array_filter($allFieldTypes, function (string $class) use ($fieldTypeConfiguration): bool {
                /** @var FieldTypeDefinitionInterface $instance */
                $instance = new $class;
                $config = $instance->configure();
                $data = $config->data();

                return $fieldTypeConfiguration->isFieldTypeAllowed($data->key);
            });
        }

        $this->cachedFieldTypes = $allFieldTypes;

        return $this->cachedFieldTypes;
    }

    public function getFieldType(?string $fieldType): ?FieldTypeData
    {
        if ($fieldType === null) {
            return null;
        }

        $this->toCollection();

        return $this->cachedData[$fieldType] ?? null;
    }

    /**
     * Get a field type instance by key.
     */
    public function getFieldTypeInstance(string $key): ?FieldTypeDefinitionInterface
    {
        if (isset($this->cachedInstances[$key])) {
            return $this->cachedInstances[$key];
        }

        // Build collection if needed (which also caches instances)
        $this->toCollection();

        return $this->cachedInstances[$key] ?? null;
    }

    public function toCollection(): FieldTypeCollection
    {
        if (isset($this->cachedCollection)) {
            return $this->cachedCollection;
        }

        $fieldTypes = [];

        foreach ($this->getFieldTypes() as $fieldTypeClass) {
            /** @var FieldTypeDefinitionInterface $fieldType */
            $fieldType = new $fieldTypeClass;
            $config = $fieldType->configure();

            $data = $config->data();

            $fieldTypes[$data->key] = $data;
            $this->cachedData[$data->key] = $data;

            // Cache the instance
            $this->cachedInstances[$data->key] = $fieldType;
        }

        return $this->cachedCollection = FieldTypeCollection::make($fieldTypes)->sortBy('priority', SORT_NATURAL)->values();
    }
}

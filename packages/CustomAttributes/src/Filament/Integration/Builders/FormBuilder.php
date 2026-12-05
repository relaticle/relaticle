<?php

declare(strict_types=1);

// ABOUTME: Builder for creating Filament form schemas from custom fields
// ABOUTME: Handles form generation with sections, validation, and field dependencies

namespace Relaticle\CustomAttributes\Filament\Integration\Builders;

use Illuminate\Support\Collection;
use Relaticle\CustomAttributes\Enums\CustomFieldsFeature;
use Relaticle\CustomAttributes\FeatureSystem\FeatureManager;
use Relaticle\CustomAttributes\Filament\Integration\Factories\FieldComponentFactory;
use Relaticle\CustomAttributes\Filament\Integration\Factories\SectionComponentFactory;
use Relaticle\CustomAttributes\Models\CustomField;
use Relaticle\CustomAttributes\Models\CustomFieldSection;
use Relaticle\CustomAttributes\Services\Visibility\CoreVisibilityLogicService;

final class FormBuilder extends BaseBuilder
{
    private ?bool $withoutSections = null;

    public function build(): FormContainer
    {
        $container = FormContainer::make()
            ->forModel($this->explicitModel ?? null)
            ->only($this->only)
            ->except($this->except)
            ->onlySections($this->onlySections);

        // Only set withoutSections if explicitly configured
        if ($this->withoutSections !== null) {
            $container->withoutSections($this->withoutSections);
        }

        return $container;
    }

    public function withoutSections(bool $withoutSections = true): static
    {
        $this->withoutSections = $withoutSections;

        return $this;
    }

    private function getDependentFieldCodes(Collection $fields): array
    {
        $service = resolve(CoreVisibilityLogicService::class);
        $dependentCodes = [];

        foreach ($fields as $field) {
            $dependentCodes = array_merge(
                $dependentCodes,
                $service->getDependentFields($field),
            );

            $validationRules = $field->validation_rules;
            if ($validationRules) {
                foreach (['min_date', 'max_date'] as $constraintKey) {
                    $constraint = $validationRules->get($constraintKey);
                    if (is_array($constraint) && ($constraint['anchor'] ?? null) === 'custom_field' && isset($constraint['field_reference'])) {
                        $dependentCodes[] = $constraint['field_reference'];
                    }
                }
            }
        }

        return array_unique($dependentCodes);
    }

    /**
     * @return Collection<int, CustomField>
     */
    public function fields(): Collection
    {
        return $this->getAllFields();
    }

    public function values(): Collection
    {
        $fieldComponentFactory = resolve(FieldComponentFactory::class);
        $sectionComponentFactory = resolve(SectionComponentFactory::class);

        // Use getAllFields() which handles sectionless mode properly
        $allFields = $this->getAllFields();
        $dependentFieldCodes = $this->getDependentFieldCodes($allFields);

        // Resolve record for visibility (null for create forms, which fail open)
        $record = isset($this->model) && $this->model->exists ? $this->model : null;

        $createField = fn (CustomField $customField) => $fieldComponentFactory->create(
            $customField,
            $dependentFieldCodes,
            $allFields,
            $record
        );

        // Return flat fields if sections are disabled or withoutSections is set
        $sectionsDisabled = ! FeatureManager::isEnabled(CustomFieldsFeature::SYSTEM_SECTIONS);
        if ($this->withoutSections || $sectionsDisabled) {
            return $allFields->map($createField);
        }

        return $this->getFilteredSections()
            ->map(function (CustomFieldSection $section) use ($sectionComponentFactory, $createField, $allFields, $record) {
                $fields = $section->fields->map($createField);

                return $fields->isEmpty()
                    ? null
                    : $sectionComponentFactory->create($section, $allFields, $record)->schema($fields->toArray());
            })
            ->filter();
    }
}

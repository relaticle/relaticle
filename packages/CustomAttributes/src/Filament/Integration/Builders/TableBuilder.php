<?php

declare(strict_types=1);

// ABOUTME: Builder for creating Filament table columns and filters from custom fields
// ABOUTME: Provides fluent API for generating table components with filtering support

namespace Relaticle\CustomAttributes\Filament\Integration\Builders;

use Illuminate\Support\Collection;
use Relaticle\CustomAttributes\Enums\CustomFieldsFeature;
use Relaticle\CustomAttributes\FeatureSystem\FeatureManager;
use Relaticle\CustomAttributes\Filament\Integration\Factories\FieldColumnFactory;
use Relaticle\CustomAttributes\Filament\Integration\Factories\FieldFilterFactory;
use Relaticle\CustomAttributes\Models\CustomField;

final class TableBuilder extends BaseBuilder
{
    public function columns(): Collection
    {
        if (! FeatureManager::isEnabled(CustomFieldsFeature::UI_TABLE_COLUMNS)) {
            return collect();
        }

        $fieldColumnFactory = resolve(FieldColumnFactory::class);

        return $this->getFields()
            ->filter(fn (CustomField $field): bool => $field->typeData->tableColumn !== null)
            ->map(fn (CustomField $field) => $fieldColumnFactory->create($field))
            ->values();
    }

    public function filters(): Collection
    {
        if (! FeatureManager::isEnabled(CustomFieldsFeature::UI_TABLE_FILTERS)) {
            return collect();
        }

        $fieldFilterFactory = resolve(FieldFilterFactory::class);

        return $this->getFields()
            ->filter(fn (CustomField $field): bool => $field->isFilterable() && $field->typeData->tableFilter !== null)
            ->map(fn (CustomField $field) => $fieldFilterFactory->create($field))
            ->filter()
            ->values();
    }
}

<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Builders;

use Illuminate\Support\Collection;
use Relaticle\CustomAttributes\Enums\CustomAttributesFeature;
use Relaticle\CustomAttributes\FeatureSystem\FeatureManager;
use Relaticle\CustomAttributes\Filament\Integration\Factories\FieldColumnFactory;
use Relaticle\CustomAttributes\Models\CustomAttribute;

final class TableBuilder extends BaseBuilder
{
    public function columns(): Collection
    {
        if (! FeatureManager::isEnabled(CustomAttributesFeature::UI_TABLE_COLUMNS)) {
            return collect();
        }

        $fieldColumnFactory = resolve(FieldColumnFactory::class);

        return $this->getFields()
            ->filter(fn (CustomAttribute $field): bool => $field->typeData->tableColumn !== null)
            ->map(fn (CustomAttribute $field) => $fieldColumnFactory->create($field))
            ->values();
    }
}

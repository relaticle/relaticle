<?php

declare(strict_types=1);

// ABOUTME: Builder for creating Filament export columns from custom fields
// ABOUTME: Handles CSV/Excel export generation

namespace Relaticle\CustomAttributes\Filament\Integration\Builders;

use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Container\CircularDependencyException;
use Illuminate\Support\Collection;
use Relaticle\CustomAttributes\Contracts\ValueResolvers;
use Relaticle\CustomAttributes\Facades\CustomFieldsType;
use Relaticle\CustomAttributes\Filament\Integration\Factories\ExportColumnFactory;
use Relaticle\CustomAttributes\Models\CustomField;

final class ExporterBuilder extends BaseBuilder
{
    /**
     * @throws BindingResolutionException
     * @throws CircularDependencyException
     */
    public function columns(): Collection
    {
        $exportColumnFactory = resolve(ExportColumnFactory::class);

        return $this->getFields()
            ->map(function (CustomField $field) use ($exportColumnFactory) {
                $column = $exportColumnFactory->create($field);

                return $column->state(function (mixed $record) use ($field) {
                    $valueResolver = resolve(ValueResolvers::class);

                    $value = $valueResolver->resolve(
                        record: $record,
                        customField: $field,
                        exportable: true
                    );

                    $transformer = CustomFieldsType::getFieldTypeInstance($field->typeData->key)
                        ?->configure()
                        ->getExportTransformer();

                    return $transformer ? $transformer($value) : $value;
                });
            })
            ->values();
    }
}

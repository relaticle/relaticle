<?php

declare(strict_types=1);

// ABOUTME: Builder for creating Filament export columns from custom fields
// ABOUTME: Handles CSV/Excel export generation with visibility support

namespace Relaticle\CustomAttributes\Filament\Integration\Builders;

use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Container\CircularDependencyException;
use Illuminate\Support\Collection;
use Relaticle\CustomAttributes\Contracts\ValueResolvers;
use Relaticle\CustomAttributes\Facades\CustomFieldsType;
use Relaticle\CustomAttributes\Filament\Integration\Builders\Concerns\ResolvesFields;
use Relaticle\CustomAttributes\Filament\Integration\Factories\ExportColumnFactory;
use Relaticle\CustomAttributes\Models\CustomField;
use Relaticle\CustomAttributes\Services\Visibility\BackendVisibilityService;

final class ExporterBuilder extends BaseBuilder
{
    use ResolvesFields;

    /**
     * @throws BindingResolutionException
     * @throws CircularDependencyException
     */
    public function columns(): Collection
    {
        $exportColumnFactory = resolve(ExportColumnFactory::class);
        $backendVisibilityService = resolve(BackendVisibilityService::class);

        $allFields = $this->getAllFields();

        return $this->getFields()
            ->filter(fn (CustomField $field): bool => $field->settings->visible_in_list ?? true)
            ->map(function (CustomField $field) use ($exportColumnFactory, $backendVisibilityService, $allFields) {
                $column = $exportColumnFactory->create($field);

                // Wrap the existing state with visibility check
                return $column->state(function (mixed $record) use ($field, $backendVisibilityService, $allFields) {
                    // Check visibility for this specific record
                    if (! $backendVisibilityService->isFieldVisible($record, $field, $allFields)) {
                        return null; // Don't export values for hidden fields
                    }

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

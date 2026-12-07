<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Builders;

use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Container\CircularDependencyException;
use Illuminate\Support\Collection;
use Relaticle\CustomAttributes\Contracts\ValueResolvers;
use Relaticle\CustomAttributes\Facades\CustomAttributesType;
use Relaticle\CustomAttributes\Filament\Integration\Factories\ExportColumnFactory;
use Relaticle\CustomAttributes\Models\CustomAttribute;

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
            ->map(function (CustomAttribute $field) use ($exportColumnFactory) {
                $column = $exportColumnFactory->create($field);

                return $column->state(function (mixed $record) use ($field) {
                    $valueResolver = resolve(ValueResolvers::class);

                    $value = $valueResolver->resolve(
                        record: $record,
                        customAttribute: $field,
                        exportable: true
                    );

                    $transformer = CustomAttributesType::getFieldTypeInstance($field->typeData->key)
                        ?->configure()
                        ->getExportTransformer();

                    return $transformer ? $transformer($value) : $value;
                });
            })
            ->values();
    }
}

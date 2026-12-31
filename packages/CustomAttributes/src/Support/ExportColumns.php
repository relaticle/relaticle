<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Support;

use Filament\Actions\Exports\ExportColumn;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Relaticle\CustomAttributes\Contracts\ValueResolvers;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Facades\CustomAttributesType;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomAttributes;
use Relaticle\CustomAttributes\Models\CustomAttribute;

/**
 * A column of an export file for each custom attribute of a model.
 */
final readonly class ExportColumns
{
    /**
     * @param  class-string<Model&HasCustomAttributes>  $model
     * @return Collection<int, ExportColumn>
     */
    public static function of(string $model): Collection
    {
        return CustomAttributes::newCustomAttributeModel()::forMorphEntity($model)
            ->with('options')
            ->orderBy('sort_order')
            ->get()
            ->filter(static fn (CustomAttribute $attribute): bool => $attribute->typeData !== null)
            ->map(self::column(...))
            ->values();
    }

    private static function column(CustomAttribute $attribute): ExportColumn
    {
        return ExportColumn::make($attribute->getFieldName())
            ->label($attribute->name)
            ->state(static function (Model&HasCustomAttributes $record) use ($attribute): mixed {
                $value = resolve(ValueResolvers::class)->resolve(record: $record, customAttribute: $attribute, exportable: true);
                $transform = CustomAttributesType::getFieldTypeInstance($attribute->type)?->configure()->getExportTransformer();

                return $transform === null ? $value : $transform($value);
            });
    }
}

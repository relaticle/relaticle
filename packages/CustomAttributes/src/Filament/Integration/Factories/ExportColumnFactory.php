<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Factories;

use Filament\Actions\Exports\ExportColumn;
use Relaticle\CustomAttributes\Contracts\ValueResolvers;
use Relaticle\CustomAttributes\Models\CustomAttribute;

final readonly class ExportColumnFactory
{
    public function __construct(
        private ValueResolvers $valueResolver
    ) {}

    public function create(CustomAttribute $customAttribute): ExportColumn
    {
        return ExportColumn::make($customAttribute->getFieldName())
            ->label($customAttribute->name)
            ->state(fn (mixed $record): mixed => $this->valueResolver->resolve(
                record: $record,
                customAttribute: $customAttribute,
                exportable: true
            ));
    }
}

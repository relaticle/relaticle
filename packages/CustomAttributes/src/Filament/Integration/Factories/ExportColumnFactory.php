<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Factories;

use Filament\Actions\Exports\ExportColumn;
use Relaticle\CustomAttributes\Contracts\ValueResolvers;
use Relaticle\CustomAttributes\Models\CustomField;

final readonly class ExportColumnFactory
{
    public function __construct(
        private ValueResolvers $valueResolver
    ) {}

    public function create(CustomField $customField): ExportColumn
    {
        return ExportColumn::make($customField->getFieldName())
            ->label($customField->name)
            ->state(fn (mixed $record): mixed => $this->valueResolver->resolve(
                record: $record,
                customField: $customField,
                exportable: true
            ));
    }
}

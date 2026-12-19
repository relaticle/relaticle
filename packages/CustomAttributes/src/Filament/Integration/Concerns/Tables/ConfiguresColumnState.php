<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Concerns\Tables;

use Filament\Tables\Columns\Column;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomAttributes;
use Relaticle\CustomAttributes\Models\CustomAttribute;

trait ConfiguresColumnState
{
    /**
     * Configure state retrieval for a column.
     */
    protected function configureState(Column $column, CustomAttribute $customAttribute): Column
    {
        return $column->getStateUsing(
            fn (HasCustomAttributes $record): mixed => $record->getCustomAttributeValue($customAttribute)
        );
    }
}

<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Concerns\Tables;

use Filament\Tables\Columns\Column;
use Relaticle\CustomAttributes\Models\CustomAttribute;

trait ConfiguresColumnLabel
{
    /**
     * Configure label for a column.
     */
    protected function configureLabel(Column $column, CustomAttribute $customAttribute): Column
    {
        return $column->label($customAttribute->name);
    }
}

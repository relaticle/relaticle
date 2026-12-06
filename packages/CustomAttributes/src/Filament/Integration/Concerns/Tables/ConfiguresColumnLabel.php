<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Concerns\Tables;

use Filament\Tables\Columns\Column;
use Relaticle\CustomAttributes\Models\CustomField;

trait ConfiguresColumnLabel
{
    /**
     * Configure label for a column.
     */
    protected function configureLabel(Column $column, CustomField $customField): Column
    {
        return $column->label($customField->name);
    }
}

<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Base;

use Filament\Tables\Columns\Column as BaseColumn;
use Relaticle\CustomAttributes\Contracts\TableColumnInterface;
use Relaticle\CustomAttributes\Models\CustomAttribute;

abstract class AbstractTableColumn implements TableColumnInterface
{
    /**
     * Create and configure a table column.
     */
    abstract public function make(CustomAttribute $customAttribute): BaseColumn;
}

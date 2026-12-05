<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Base;

use Filament\Tables\Columns\Column as BaseColumn;
use Relaticle\CustomAttributes\Contracts\TableColumnInterface;
use Relaticle\CustomAttributes\Models\CustomField;

/**
 * ABOUTME: Abstract base class for table column components providing common structure.
 * ABOUTME: Eliminates duplication across column classes by providing a consistent pattern.
 */
abstract class AbstractTableColumn implements TableColumnInterface
{
    /**
     * Create and configure a table column.
     */
    abstract public function make(CustomField $customField): BaseColumn;
}

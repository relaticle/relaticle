<?php

declare(strict_types=1);

namespace App\Domain\Records\Data;

/**
 * The column whose values part the rows of a list into groups.
 */
final readonly class RowGroup
{
    /**
     * @param  'asc'|'desc'  $direction
     */
    public function __construct(public TableColumn $column, public string $direction) {}
}

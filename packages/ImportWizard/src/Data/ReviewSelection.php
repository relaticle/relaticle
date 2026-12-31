<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Data;

use Relaticle\ImportWizard\Enums\ReviewFilter;
use Relaticle\ImportWizard\Enums\SortDirection;
use Relaticle\ImportWizard\Enums\SortField;

/**
 * Which values of which column a member looks at.
 */
final readonly class ReviewSelection
{
    public function __construct(
        public ColumnData $column,
        public ReviewFilter $filter = ReviewFilter::All,
        public string $search = '',
        public SortField $sort = SortField::Count,
        public SortDirection $direction = SortDirection::Desc,
        public int $page = 1,
    ) {}
}

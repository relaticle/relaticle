<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Queries;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Relaticle\ImportWizard\Enums\ReviewFilter;
use Relaticle\ImportWizard\Enums\SortDirection;
use Relaticle\ImportWizard\Enums\SortField;
use Relaticle\ImportWizard\Store\ImportRow;
use Relaticle\ImportWizard\Store\ImportStore;

/**
 * The different values of one column of the file, each with the number of rows that hold it.
 */
final readonly class ReviewValuesQuery
{
    private const int PER_PAGE = 100;

    /** @return LengthAwarePaginator<int, ImportRow> */
    public function paginate(ImportStore $store, string $column, ReviewFilter $filter, string $search, SortField $sort, SortDirection $direction, int $page): LengthAwarePaginator
    {
        return $store->query()
            ->uniqueValuesFor($column)
            ->forFilter($filter, $column)
            ->when(filled($search), fn (Builder $query) => $query->searchValue($column, $search))
            ->orderBy($sort->value, $direction->value)
            ->paginate(self::PER_PAGE, page: $page);
    }
}

<?php

declare(strict_types=1);

namespace App\Queries\Sorts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Spatie\QueryBuilder\Sorts\Sort;

/**
 * @implements Sort<Model>
 */
final readonly class NullsLastSort implements Sort
{
    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    public function __invoke(Builder $query, bool $descending, string $property): void
    {
        $model = $query->getModel();
        $alias = 'nulls_last_row';

        // Rows without a value sort last in both directions, without a NULLS LAST clause.
        $hasValue = $model->newQuery()->toBase()
            ->from($model->getTable().' as '.$alias)
            ->selectRaw('count(*)')
            ->whereColumn($alias.'.'.$model->getKeyName(), $model->getQualifiedKeyName())
            ->whereNotNull($alias.'.'.$property);

        $query
            ->orderByDesc($hasValue)
            ->orderBy($query->qualifyColumn($property), $descending ? 'desc' : 'asc');
    }
}

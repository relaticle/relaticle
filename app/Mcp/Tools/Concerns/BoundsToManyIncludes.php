<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Relations\Relation;

// List and show tools must agree on these, or one of them expands an include unbounded.
trait BoundsToManyIncludes
{
    /** @var list<string> */
    private const array TO_MANY_INCLUDES = [
        'assignees',
        'companies',
        'notes',
        'opportunities',
        'people',
        'tasks',
    ];

    /**
     * @param  array<int, mixed>  $includes
     * @return list<string>
     */
    protected function toManyIncludes(array $includes): array
    {
        return array_values(array_intersect($includes, self::TO_MANY_INCLUDES));
    }

    /**
     * @return Closure(Relation<*, *, *>): void
     */
    protected function newestFirst(int $limit): Closure
    {
        return function (Relation $query) use ($limit): void {
            $related = $query->getRelated();

            $query
                ->orderByDesc($related->qualifyColumn('created_at'))
                ->orderByDesc($related->qualifyColumn('id'))
                ->limit($limit);
        };
    }
}

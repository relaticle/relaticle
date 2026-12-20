<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Concerns;

/**
 * The relationships a record can hold many of.
 *
 * List and show tools cap them and report truncation, a list tool per item. Both have
 * to agree on which relationships they are, or one tool expands an include unbounded.
 */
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
}

<?php

declare(strict_types=1);

namespace App\Domain\Records\Data;

use App\Models\CustomAttribute;

final readonly class RelatedRows
{
    /**
     * @param  list<CustomAttribute>  $searched
     * @param  'asc'|'desc'  $direction
     */
    public function __construct(
        public string $search,
        public array $searched,
        public ?TableColumn $sort,
        public string $direction,
        public int $perPage,
        public int $page,
    ) {}
}

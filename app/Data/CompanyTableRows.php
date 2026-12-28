<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\CustomAttribute;
use App\Queries\ViewerZone;

final readonly class CompanyTableRows
{
    /**
     * @param  array<array-key, mixed>  $conditions
     * @param  list<array{column: TableColumn, direction: 'asc'|'desc'}>  $sorts
     * @param  list<CustomAttribute>  $attributes
     */
    public function __construct(
        public array $conditions,
        public ViewerZone $zone,
        public ?string $deleted = null,
        public array $sorts = [],
        public array $attributes = [],
        public int $perPage = 25,
        public int $page = 1,
    ) {}
}

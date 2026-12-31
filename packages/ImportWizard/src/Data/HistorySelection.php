<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Data;

use Relaticle\ImportWizard\Enums\ImportEntityType;
use Relaticle\ImportWizard\Enums\ImportStatus;
use Relaticle\ImportWizard\Enums\SortDirection;

/**
 * Which past imports a member looks at.
 */
final readonly class HistorySelection
{
    public const array PAGE_SIZES = [25, 50, 100];

    public function __construct(
        public string $search = '',
        public ?ImportEntityType $type = null,
        public ?ImportStatus $status = null,
        public SortDirection $direction = SortDirection::Desc,
        public int $page = 1,
        public int $perPage = self::PAGE_SIZES[0],
    ) {}
}

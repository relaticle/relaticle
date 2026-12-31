<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Data;

use Relaticle\EmailIntegration\Enums\OutboxTab;

/**
 * What one list of the email page is asked to show. `sort` is empty while the list keeps its own order.
 */
final readonly class EmailListState
{
    /**
     * @param  array{column: string, direction: 'asc'|'desc'}|null  $sort
     */
    public function __construct(
        public string $search = '',
        public ?array $sort = null,
        public OutboxTab $status = OutboxTab::QUEUED,
        public int $page = 1,
        public int $perPage = 25,
    ) {}
}

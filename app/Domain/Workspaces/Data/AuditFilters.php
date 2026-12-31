<?php

declare(strict_types=1);

namespace App\Domain\Workspaces\Data;

use App\Enums\CreationSource;
use Carbon\CarbonImmutable;

/**
 * What the reader of the audit trail narrows it down to.
 */
final readonly class AuditFilters
{
    /**
     * @param  ?string  $type  The morph alias of a record.
     * @param  ?CarbonImmutable  $from  The first moment that counts.
     * @param  ?CarbonImmutable  $before  The first moment that no longer counts.
     */
    public function __construct(
        public string $search = '',
        public ?string $event = null,
        public ?string $type = null,
        public ?string $causer = null,
        public ?CreationSource $source = null,
        public ?CarbonImmutable $from = null,
        public ?CarbonImmutable $before = null,
        public bool $isOldestFirst = false,
    ) {}
}

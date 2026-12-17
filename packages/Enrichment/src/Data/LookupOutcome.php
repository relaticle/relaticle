<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Data;

use Relaticle\Enrichment\Enums\EnrichmentStatus;

final readonly class LookupOutcome
{
    public bool $matched;

    /** @param list<Candidate> $candidates */
    public function __construct(public EnrichmentStatus $status, public array $candidates = [])
    {
        $this->matched = $candidates !== [];
    }
}

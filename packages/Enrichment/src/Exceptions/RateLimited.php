<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Exceptions;

use RuntimeException;

final class RateLimited extends RuntimeException
{
    public function __construct(public readonly int $retryAfter)
    {
        parent::__construct('rate_limited');
    }
}

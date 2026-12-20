<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Exceptions;

use RuntimeException;

final class DeliveryWaiting extends RuntimeException
{
    public const int RECHECK_MINUTES = 1;

    public function __construct(public readonly string $reason)
    {
        parent::__construct("Unattended step waits: $reason");
    }
}

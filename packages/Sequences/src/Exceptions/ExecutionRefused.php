<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Exceptions;

use RuntimeException;

final class ExecutionRefused extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct("Unattended step refused: $reason");
    }
}

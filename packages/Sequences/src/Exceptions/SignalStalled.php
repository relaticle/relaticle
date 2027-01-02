<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Exceptions;

use RuntimeException;

final class SignalStalled extends RuntimeException
{
    public static function after(string $signalId, string $kind, int $attempts): self
    {
        return new self("Sequence signal [$signalId] of kind [$kind] is still unprocessed after $attempts attempts. It is retried hourly.");
    }
}

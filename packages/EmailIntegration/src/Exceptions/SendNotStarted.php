<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Exceptions;

use RuntimeException;
use Throwable;

/** The mailbox could not be reached with a valid token, so this attempt never asked the provider to send. */
final class SendNotStarted extends RuntimeException
{
    public static function because(Throwable $previous): self
    {
        return new self($previous->getMessage(), previous: $previous);
    }
}

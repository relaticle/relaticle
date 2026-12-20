<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Exceptions;

use RuntimeException;
use Throwable;

final class MailMessageUnresolved extends RuntimeException
{
    public static function forMessage(string $accountId, Throwable $previous): self
    {
        return new self("A message id of account {$accountId} could not be resolved.", 404, $previous);
    }
}

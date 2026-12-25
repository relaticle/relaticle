<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Exceptions;

use Carbon\CarbonImmutable;
use RuntimeException;

final class DeliveryWaiting extends RuntimeException
{
    public const int RECHECK_MINUTES = 1;

    public function __construct(public readonly string $reason, private readonly ?CarbonImmutable $until = null)
    {
        parent::__construct("Unattended step waits: $reason");
    }

    public function recheckAt(): CarbonImmutable
    {
        return $this->until ?? now()->addMinutes(self::RECHECK_MINUTES);
    }
}

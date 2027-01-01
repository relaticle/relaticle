<?php

declare(strict_types=1);

namespace App\Domain\Account\Data;

use Carbon\CarbonImmutable;

final readonly class BrowserSession
{
    public function __construct(
        public ?string $platform,
        public ?string $browser,
        public bool $isDesktop,
        public ?string $ipAddress,
        public bool $isCurrent,
        public CarbonImmutable $lastActiveAt,
    ) {}
}

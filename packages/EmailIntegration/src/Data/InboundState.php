<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Data;

use Carbon\CarbonInterface;

final readonly class InboundState
{
    public function __construct(
        public ?string $gap,
        public ?CarbonInterface $gapSince,
        public ?CarbonInterface $coveredAt,
        public string $seen,
    ) {}
}

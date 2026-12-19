<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Data;

use Carbon\CarbonImmutable;
use Relaticle\CustomAttributes\Enums\WriteSource;

final readonly class ValueChange
{
    public function __construct(
        public WriteSource $source,
        public string $actor,
        public ?string $avatarUrl,
        public CarbonImmutable $at,
        public ?string $value,
    ) {}
}

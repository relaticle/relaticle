<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Data;

use Illuminate\Database\Eloquent\Model;
use Relaticle\CustomAttributes\Enums\WriteSource;
use Spatie\LaravelData\Data;

final class WriteContext extends Data
{
    /** @param list<string> $citations */
    public function __construct(
        public readonly WriteSource $source,
        public readonly ?Model $actor,
        public readonly ?float $confidence = null,
        public readonly ?string $reasoning = null,
        public readonly array $citations = [],
    ) {}
}

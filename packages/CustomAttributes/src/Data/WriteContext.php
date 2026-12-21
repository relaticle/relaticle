<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Data;

use Illuminate\Database\Eloquent\Model;
use Relaticle\CustomAttributes\Enums\WriteSource;

final readonly class WriteContext
{
    /** @param list<string> $citations */
    public function __construct(
        public WriteSource $source,
        public ?Model $actor,
        public ?float $confidence = null,
        public ?string $reasoning = null,
        public array $citations = [],
        public ?string $attributeCode = null,
    ) {}
}

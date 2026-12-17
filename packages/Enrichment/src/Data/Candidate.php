<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Data;

use Spatie\LaravelData\Data;

final class Candidate extends Data
{
    /**
     * @param  array<string, string>  $values
     * @param  array<string, string>  $profile
     * @param  list<array{key: string, company?: string}>  $evidence
     */
    public function __construct(
        public readonly string $id,
        public readonly array $values,
        public readonly array $profile,
        public readonly array $evidence,
    ) {}
}

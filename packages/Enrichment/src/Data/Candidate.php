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
     * @param  array<string, string|int|list<string>>  $fields
     */
    public function __construct(
        public readonly string $id,
        public readonly array $values,
        public readonly array $profile,
        public readonly array $evidence,
        public readonly array $fields = [],
    ) {}

    /** @param array<string, string> $values */
    public function withValues(array $values): self
    {
        return new self($this->id, $values, $this->profile, $this->evidence, $this->fields);
    }
}

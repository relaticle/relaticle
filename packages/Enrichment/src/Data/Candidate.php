<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Data;

final readonly class Candidate
{
    /**
     * @param  array<string, string>  $values
     * @param  array<string, string|int|list<string>>  $fields
     */
    public function __construct(
        public string $id,
        public array $values,
        public string $source,
        public array $fields = [],
    ) {}

    /** @param array<string, string> $values */
    public function withValues(array $values): self
    {
        return new self($this->id, $values, $this->source, $this->fields);
    }
}

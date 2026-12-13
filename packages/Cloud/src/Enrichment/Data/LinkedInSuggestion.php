<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Enrichment\Data;

final readonly class LinkedInSuggestion
{
    /** @param list<string> $evidence */
    public function __construct(
        public string $url,
        public ?string $name,
        public ?string $title,
        public ?string $company,
        public array $evidence,
    ) {}
}

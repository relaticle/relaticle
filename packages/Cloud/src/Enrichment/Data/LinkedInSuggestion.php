<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Enrichment\Data;

use Illuminate\Support\Str;

final readonly class LinkedInSuggestion
{
    public string $id;

    /** @param list<string> $evidence */
    public function __construct(
        public string $url,
        public ?string $name,
        public ?string $title,
        public ?string $company,
        public array $evidence,
    ) {
        $this->id = (string) Str::uuid();
    }
}

<?php

declare(strict_types=1);

namespace App\Data;

final readonly class OpportunityStages
{
    /**
     * @param  array<string, string>  $names
     * @param  list<string>  $won
     * @param  list<string>  $lost
     */
    public function __construct(
        public array $names,
        public array $won,
        public array $lost,
    ) {}
}

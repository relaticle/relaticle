<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Data;

use Carbon\CarbonImmutable;

final readonly class StepOutcome
{
    public function __construct(
        public string $result,
        public ?CarbonImmutable $attemptedAt = null,
        public ?int $revision = null,
        public ?string $taskId = null,
        public ?string $emailId = null,
    ) {}

    public function attempted(): bool
    {
        return in_array($this->result, ['sent', 'completed'], true);
    }
}

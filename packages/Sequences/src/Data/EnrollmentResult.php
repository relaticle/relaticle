<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Data;

final readonly class EnrollmentResult
{
    public function __construct(public string $disposition, public string $reason, public ?string $enrollmentId = null) {}
}

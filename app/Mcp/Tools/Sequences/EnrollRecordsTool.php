<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Sequences;

use App\Mcp\Tools\Concerns\HandlesSequence;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Relaticle\Sequences\Data\SequenceOperation;

#[Title('Enroll Records in Sequence')]
final class EnrollRecordsTool extends Tool
{
    use HandlesSequence;

    protected function operation(): string
    {
        return SequenceOperation::ENROLL;
    }
}

<?php

declare(strict_types=1);

namespace Relaticle\Chat\Tools\Sequences;

use Laravel\Ai\Contracts\Tool;
use Relaticle\Chat\Tools\Sequences\Concerns\ReadsSequences;
use Relaticle\Sequences\Data\SequenceOperation;

final class ListSequenceRunsTool implements Tool
{
    use ReadsSequences;

    protected function operation(): string
    {
        return SequenceOperation::RUNS;
    }
}

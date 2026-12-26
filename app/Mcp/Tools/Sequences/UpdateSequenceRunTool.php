<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Sequences;

use App\Mcp\Tools\Concerns\HandlesSequence;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Relaticle\Sequences\Data\SequenceOperation;

#[Title('Update Sequence Run')]
final class UpdateSequenceRunTool extends Tool
{
    use HandlesSequence;

    protected function operation(): string
    {
        return SequenceOperation::COMMAND;
    }
}

<?php

declare(strict_types=1);

namespace Relaticle\Chat\Tools\Sequences;

use Laravel\Ai\Contracts\Tool;
use Relaticle\Chat\Tools\Sequences\Concerns\ProposesSequenceChange;
use Relaticle\Sequences\Data\SequenceOperation;

final class UpdateSequenceRunTool implements Tool
{
    use ProposesSequenceChange;

    protected function operation(): string
    {
        return SequenceOperation::COMMAND;
    }
}

<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Exceptions;

use RuntimeException;

final class AnswerLost extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('answer_lost');
    }
}

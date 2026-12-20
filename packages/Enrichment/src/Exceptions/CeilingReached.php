<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Exceptions;

use DomainException;

final class CeilingReached extends DomainException
{
    public function __construct()
    {
        parent::__construct('ceiling');
    }
}

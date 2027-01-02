<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Exceptions;

use RuntimeException;

final class AddressSetChanged extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('A run was linked to the conversation while its address keys were taken. The signal is processed again.');
    }
}

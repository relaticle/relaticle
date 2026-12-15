<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Exceptions;

use Exception;

final class FieldTypeNotOptionableException extends Exception
{
    public function __construct()
    {
        parent::__construct('This field type is not optionable.');
    }
}

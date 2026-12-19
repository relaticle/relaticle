<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Exceptions;

use Exception;

final class CustomAttributeAlreadyExistsException extends Exception
{
    public static function whenAdding(string $code): self
    {
        throw new self(sprintf('Could not create custom attribute `%s` because it already exists', $code));
    }
}

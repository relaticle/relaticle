<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Exceptions;

use Exception;

final class CustomAttributeDoesNotExistException extends Exception
{
    public static function whenUpdating(string $code): self
    {
        return new self(sprintf('Could not update custom attribute `%s` because it does not exist', $code));
    }

    public static function whenDeleting(string $code): self
    {
        return new self(sprintf('Could not delete custom attribute `%s` because it does not exist', $code));
    }

    public static function whenActivating(string $code): self
    {
        return new self(sprintf('Could not activate custom attribute `%s` because it does not exist', $code));
    }

    public static function whenDeactivating(string $code): self
    {
        return new self(sprintf('Could not deactivate custom attribute `%s` because it does not exist', $code));
    }
}

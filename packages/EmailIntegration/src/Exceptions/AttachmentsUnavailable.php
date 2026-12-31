<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Exceptions;

use RuntimeException;

final class AttachmentsUnavailable extends RuntimeException
{
    /**
     * @param  list<string>  $files
     */
    private function __construct(public readonly array $files)
    {
        parent::__construct('Some files of the email could not be read.');
    }

    /**
     * @param  list<string>  $files
     */
    public static function named(array $files): self
    {
        return new self($files);
    }
}

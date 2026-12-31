<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * An error in the script of a React page, told by the browser. The log and Sentry read `context()`.
 */
final class ReactPageException extends RuntimeException
{
    public function __construct(string $message, public readonly string $page, private readonly string $stack)
    {
        parent::__construct($message);
    }

    /**
     * @return array<string, string>
     */
    public function context(): array
    {
        return ['page' => $this->page, 'stack' => $this->stack];
    }
}

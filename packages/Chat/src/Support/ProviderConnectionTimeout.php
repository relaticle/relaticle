<?php

declare(strict_types=1);

namespace Relaticle\Chat\Support;

use Illuminate\Http\Client\ConnectionException;
use Laravel\Ai\Exceptions\ProviderConnectionException;
use Throwable;

final readonly class ProviderConnectionTimeout
{
    public static function matches(?Throwable $exception): bool
    {
        $current = $exception;

        for ($depth = 0; $current instanceof Throwable && $depth < 5; $depth++) {
            if (($current instanceof ConnectionException || $current instanceof ProviderConnectionException)
                && preg_match('/cURL error 28|operation timed out|timed out/i', $current->getMessage()) === 1) {
                return true;
            }

            $current = $current->getPrevious();
        }

        return false;
    }
}

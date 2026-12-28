<?php

declare(strict_types=1);

namespace App\Support;

final readonly class Words
{
    /**
     * @return array<string, mixed>
     */
    public static function of(string $key): array
    {
        return array_replace_recursive((array) trans($key, locale: config()->string('app.fallback_locale')), (array) trans($key));
    }
}

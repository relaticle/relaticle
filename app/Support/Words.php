<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Str;

final readonly class Words
{
    /**
     * @return array<string, mixed>
     */
    public static function of(string $key): array
    {
        return array_replace_recursive((array) trans($key, locale: config()->string('app.fallback_locale')), (array) trans($key));
    }

    /**
     * German writes every noun with a capital, also inside a sentence.
     */
    public static function inSentence(string $label): string
    {
        return app()->getLocale() === 'de' ? $label : Str::lower($label);
    }
}

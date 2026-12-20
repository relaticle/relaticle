<?php

declare(strict_types=1);

namespace Relaticle\Enrichment;

final class LinkedInUrl
{
    private const string SHAPE = '~\A(?:https?://)?(?:[a-z0-9-]+\.)*linkedin\.com/%s/([^/?#\s]+)(?:/[a-z]{2}(?:[-_][a-z]{2})?)?/?(?:[?#]\S*)?\z~i';

    public static function profile(mixed $value): ?string
    {
        return self::normalize($value, 'in');
    }

    public static function company(mixed $value): ?string
    {
        return self::normalize($value, 'company');
    }

    private static function normalize(mixed $value, string $path): ?string
    {
        if (! is_string($value) || ! preg_match(sprintf(self::SHAPE, $path), trim($value), $matches)) {
            return null;
        }

        $slug = rawurldecode($matches[1]);
        if (! preg_match('/\A[\p{L}\p{N}][\p{L}\p{N}\p{M}-]*\z/u', $slug)) {
            return null;
        }

        return "https://www.linkedin.com/{$path}/".rawurlencode(mb_convert_case($slug, MB_CASE_FOLD, 'UTF-8'));
    }
}

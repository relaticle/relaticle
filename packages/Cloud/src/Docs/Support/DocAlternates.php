<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Docs\Support;

use Relaticle\Cloud\Marketing\Support\LocalizedUrl;
use Relaticle\Documentation\Support\DocsRepository;

final readonly class DocAlternates
{
    public const string STALE_ROBOTS = 'noindex, follow';

    /** @return array<string, string> */
    public static function for(string $path): array
    {
        $repository = resolve(DocsRepository::class);

        return array_filter(
            LocalizedUrl::alternates(),
            fn (string $hreflang): bool => $hreflang === 'x-default'
                || ($repository->find($path, $hreflang) ?? $repository->findCategory($path, $hreflang))?->staleTranslation !== true,
            ARRAY_FILTER_USE_KEY,
        );
    }
}

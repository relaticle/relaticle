<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Docs\Http\Controllers;

use App\Support\Locales;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Relaticle\Cloud\Docs\Support\DocsNavigation;
use Relaticle\Cloud\Marketing\Support\LocalizedUrl;
use Relaticle\Documentation\Support\DocCategory;
use Relaticle\Documentation\Support\DocsRepository;
use Relaticle\Documentation\Support\DocUrl;

final readonly class DocsNotFoundController
{
    public function __construct(
        private DocsRepository $repository,
        private DocsNavigation $navigation,
    ) {}

    public static function areaOf(string $path): ?string
    {
        return match (self::segments($path)[0] ?? null) {
            'help' => DocUrl::HELP,
            'developers' => DocUrl::DOCS,
            default => null,
        };
    }

    public function __invoke(Request $request, string $area): Response
    {
        $locale = LocalizedUrl::localeOfPath($request->path());

        if ($locale !== null) {
            Locales::apply($locale);
        }

        $category = self::segments($request->path())[1] ?? '';
        $suggestion = preg_match('/^[a-z0-9-]+$/', $category) === 1 ? $this->repository->findCategory("{$area}/{$category}") : null;

        return response()->view('cloud::docs.not-found', [
            'area' => $area,
            'nav' => $this->navigation->forArea($area),
            'suggestion' => $suggestion instanceof DocCategory ? ['label' => $suggestion->title, 'url' => DocUrl::category($suggestion)] : null,
        ], 404);
    }

    /** @return list<string> */
    private static function segments(string $path): array
    {
        $segments = explode('/', trim($path, '/'));

        return LocalizedUrl::localeOfPath($path) === null ? $segments : array_slice($segments, 1);
    }
}

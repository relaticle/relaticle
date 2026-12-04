<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Docs\Queries;

use App\Support\Locales;
use Relaticle\Cloud\Marketing\Support\LocalizedUrl;
use Relaticle\Documentation\Support\DocCategory;
use Relaticle\Documentation\Support\DocMarkdown;
use Relaticle\Documentation\Support\DocPage;
use Relaticle\Documentation\Support\DocsRepository;
use Relaticle\Documentation\Support\DocUrl;

final readonly class DocMarkdownQuery
{
    public function __construct(
        private DocsRepository $repository,
        private DocMarkdown $markdown,
    ) {}

    // A URL path carries its own language, so the locale applies only to a content path.
    public function find(string $path, string $locale): ?string
    {
        $path = $this->normalize($path);
        $isUrl = str_starts_with($path, '/');

        return Locales::within($isUrl ? $this->localeOf($path) : $locale, fn (): ?string => $this->render($path, $isUrl));
    }

    public static function notFound(string $path): string
    {
        return "No documentation page at [{$path}]. Call list_pages for every page with its URL and content path, or search_docs to find one.";
    }

    private function render(string $path, bool $isUrl): ?string
    {
        $page = $this->repository->pages()->first(
            fn (DocPage $page): bool => $path === ($isUrl ? $this->urlPath(DocUrl::page($page)) : $page->path),
        );

        if ($page instanceof DocPage) {
            return $this->markdown->page($page);
        }

        // A developer category URL serves its overview page, so only help categories answer as a category.
        $category = $this->repository->categories()->first(
            fn (DocCategory $category): bool => $category->area === DocUrl::HELP
                && $path === ($isUrl ? $this->urlPath(DocUrl::category($category)) : $category->path),
        );

        return $category instanceof DocCategory
            ? $this->markdown->category($category, $this->repository->pagesIn($category->path)->values())
            : null;
    }

    private function normalize(string $path): string
    {
        $path = trim($path);

        if (preg_match('#^https?://#i', $path) === 1) {
            $path = (string) parse_url($path, PHP_URL_PATH);
        }

        $path = (string) preg_replace('/[?#].*$/', '', $path);

        return (string) preg_replace('/\.md$/', '', rtrim($path, '/'));
    }

    private function localeOf(string $urlPath): string
    {
        $segment = explode('/', ltrim($urlPath, '/'))[0];

        return Locales::isListed($segment) ? $segment : LocalizedUrl::DEFAULT_LOCALE;
    }

    private function urlPath(string $url): string
    {
        return (string) parse_url($url, PHP_URL_PATH);
    }
}

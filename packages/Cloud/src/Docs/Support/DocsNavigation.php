<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Docs\Support;

use Relaticle\Documentation\Support\DocCategory;
use Relaticle\Documentation\Support\DocPage;
use Relaticle\Documentation\Support\DocsRepository;
use Relaticle\Documentation\Support\DocUrl;

/**
 * The navigation tree behind every documentation surface. Each tab's sidebar
 * reads one area through forArea(); the help hub lists both areas.
 *
 * @phpstan-type NavLink array{title: string, description: string, url: string, path: ?string}
 * @phpstan-type NavSection array{title: string, description: string, url: string, path: string, area: string, links: list<NavLink>}
 */
final readonly class DocsNavigation
{
    // The API reference has no content file, so it joins the REST API section as an extra link.
    private const string API_REFERENCE_CATEGORY = 'docs/rest-api';

    public function __construct(private DocsRepository $repository) {}

    /** @return list<NavSection> */
    public function __invoke(): array
    {
        return [...$this->forArea(DocUrl::HELP), ...$this->forArea(DocUrl::DOCS)];
    }

    /** @return list<NavSection> */
    public function forArea(string $area): array
    {
        return array_values($this->repository->categories()
            ->filter(fn (DocCategory $category): bool => $category->area === $area)
            ->map(fn (DocCategory $category): array => [
                'title' => $category->title,
                'description' => $category->description,
                'url' => DocUrl::category($category),
                'path' => $category->path,
                'area' => $category->area,
                'links' => $category->path === self::API_REFERENCE_CATEGORY
                    ? [...$this->links($category->path), $this->apiReferenceLink()]
                    : $this->links($category->path),
            ])
            ->all());
    }

    /** @return NavLink */
    private function apiReferenceLink(): array
    {
        return [...$this->apiReference(), 'path' => null];
    }

    /** @return array{title: string, url: string, description: string} */
    public function apiReference(): array
    {
        return [
            'title' => __('API Reference'),
            'url' => url()->to(config()->string('documentation.api_reference.url')),
            'description' => __('REST API documentation for managing CRM entities.'),
        ];
    }

    /** @return list<NavLink> */
    private function links(string $categoryPath): array
    {
        return array_values($this->repository->pagesIn($categoryPath)
            ->map(fn (DocPage $page): array => [
                'title' => $page->title,
                'description' => $page->description,
                'url' => DocUrl::page($page),
                'path' => $page->path,
            ])
            ->all());
    }
}

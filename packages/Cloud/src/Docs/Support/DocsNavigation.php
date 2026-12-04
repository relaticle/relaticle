<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Docs\Support;

use Relaticle\Documentation\Support\DocCategory;
use Relaticle\Documentation\Support\DocPage;
use Relaticle\Documentation\Support\DocsRepository;
use Relaticle\Documentation\Support\DocUrl;

/**
 * The single navigation tree behind every documentation surface: the sidebar
 * on all three page types, the help hub's section listing, and the /docs
 * index. Both areas are in one tree because the reader sees one site: an
 * article about importing data sits three links away from the MCP guide.
 *
 * @phpstan-type NavLink array{title: string, description: string, url: string, path: ?string}
 * @phpstan-type NavSection array{title: string, description: string, url: string, path: string, area: string, areaTitle: string, links: list<NavLink>}
 */
final readonly class DocsNavigation
{
    // The API reference has no content file, so it joins the REST API section as an extra link.
    private const string API_REFERENCE_CATEGORY = 'docs/rest-api';

    public function __construct(private DocsRepository $repository) {}

    /** @return list<NavSection> */
    public function __invoke(): array
    {
        return [...$this->sections(DocUrl::HELP), ...$this->sections(DocUrl::DOCS)];
    }

    /** @return list<NavSection> */
    private function sections(string $area): array
    {
        return array_values($this->repository->categories()
            ->filter(fn (DocCategory $category): bool => $category->area === $area)
            ->map(fn (DocCategory $category): array => [
                'title' => $category->title,
                'description' => $category->description,
                'url' => DocUrl::category($category),
                'path' => $category->path,
                'area' => $category->area,
                'areaTitle' => DocUrl::areaTitle($category->area),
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

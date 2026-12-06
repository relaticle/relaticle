<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Docs\Support;

use Relaticle\Documentation\Support\DocCategory;
use Relaticle\Documentation\Support\DocPage;
use Relaticle\Documentation\Support\DocsRepository;
use Relaticle\Documentation\Support\DocUrl;

/**
 * @phpstan-type NavLink array{title: string, description: string, url: string, path: string}
 * @phpstan-type NavSection array{title: string, description: string, url: string, path: string, area: string, links: list<NavLink>}
 */
final readonly class DocsNavigation
{
    public function __construct(private DocsRepository $repository) {}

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
                'links' => $this->links($category->path),
            ])
            ->all());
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

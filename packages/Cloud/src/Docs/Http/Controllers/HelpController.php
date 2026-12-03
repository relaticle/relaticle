<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Docs\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Relaticle\Cloud\Docs\Support\DocsNavigation;
use Relaticle\Cloud\Docs\Support\RenderDocMarkdown;
use Relaticle\Documentation\Support\BuildSearchIndex;
use Relaticle\Documentation\Support\DocCategory;
use Relaticle\Documentation\Support\DocPage;
use Relaticle\Documentation\Support\DocsRepository;
use Relaticle\Documentation\Support\DocUrl;
use Relaticle\Documentation\Support\HeadingAnchors;

final readonly class HelpController
{
    private const string AREA = DocUrl::HELP;

    public function __construct(
        private DocsRepository $repository,
        private RenderDocMarkdown $renderMarkdown,
        private BuildSearchIndex $buildSearchIndex,
        private DocsNavigation $navigation,
        private HeadingAnchors $headingAnchors,
    ) {}

    public function index(): View
    {
        return view('cloud::help.hub', [
            'nav' => ($this->navigation)(),
        ]);
    }

    public function category(string $category): View
    {
        $categoryPath = self::AREA."/{$category}";
        $docCategory = $this->repository->findCategory($categoryPath);

        abort_unless($docCategory instanceof DocCategory, 404);

        return view('cloud::help.category', [
            'category' => $docCategory,
            'categoryBody' => trim($docCategory->body) !== '' ? ($this->renderMarkdown)($docCategory->body) : null,
            'pages' => $this->repository->pagesIn($categoryPath)->values(),
            'nav' => ($this->navigation)(),
            'currentPath' => $docCategory->path,
        ]);
    }

    public function show(string $category, string $slug): View
    {
        $path = self::AREA."/{$category}/{$slug}";
        $page = $this->repository->find($path);

        abort_unless($page instanceof DocPage, 404);

        return view('cloud::help.article', [
            'page' => $page,
            'category' => $this->repository->findCategory(self::AREA."/{$category}"),
            'body' => ($this->renderMarkdown)($page->body),
            'headings' => $this->headingAnchors->headings($page->body),
            'related' => $this->resolveRelated($page),
            'nav' => ($this->navigation)(),
            'currentPath' => $page->path,
        ]);
    }

    public function searchIndex(): JsonResponse
    {
        return response()->json(($this->buildSearchIndex)());
    }

    /** @return Collection<int, DocPage> */
    private function resolveRelated(DocPage $page): Collection
    {
        return collect($page->related)
            ->map(fn (string $relatedPath): ?DocPage => $this->repository->find($relatedPath))
            ->filter(fn (?DocPage $related): bool => $related instanceof DocPage)
            ->values();
    }
}

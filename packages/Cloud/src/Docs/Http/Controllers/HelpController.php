<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Docs\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Relaticle\Cloud\Docs\Support\DocAlternates;
use Relaticle\Cloud\Docs\Support\DocResponder;
use Relaticle\Cloud\Docs\Support\DocsHub;
use Relaticle\Cloud\Docs\Support\DocsNavigation;
use Relaticle\Cloud\Docs\Support\LlmsTxt;
use Relaticle\Cloud\Docs\Support\RenderDocMarkdown;
use Relaticle\Documentation\Support\BuildSearchIndex;
use Relaticle\Documentation\Support\DocCategory;
use Relaticle\Documentation\Support\DocMarkdown;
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
        private DocResponder $responder,
        private DocMarkdown $markdown,
        private LlmsTxt $llmsTxt,
        private DocsHub $hub,
    ) {}

    public function index(Request $request): View|Response
    {
        return $this->responder->respond(
            $request,
            fn (): View => view('cloud::help.hub', [
                'nav' => $this->navigation->forArea(self::AREA),
                'questions' => $this->hub->questions(self::AREA),
                'startHere' => $this->hub->startHere(),
                'agentLinks' => $this->hub->agentLinks(),
                'apiReference' => $this->navigation->apiReference(),
            ]),
            $this->llmsTxt->help(...),
        );
    }

    public function category(Request $request, string $category): View|Response
    {
        $categoryPath = self::AREA."/{$category}";
        $docCategory = $this->repository->findCategory($categoryPath);

        abort_unless($docCategory instanceof DocCategory, 404);

        $pages = $this->repository->pagesIn($categoryPath)->values();

        return $this->responder->respond(
            $request,
            fn (): View => view('cloud::help.category', [
                'category' => $docCategory,
                'categoryBody' => trim($docCategory->body) !== '' ? ($this->renderMarkdown)($docCategory->body) : null,
                'pages' => $pages,
                'nav' => $this->navigation->forArea(self::AREA),
                'currentPath' => $docCategory->path,
                'robots' => $docCategory->staleTranslation ? DocAlternates::STALE_ROBOTS : null,
                'alternates' => DocAlternates::for($docCategory->path),
            ]),
            fn (): string => $this->markdown->category($docCategory, $pages),
            $docCategory->staleTranslation,
        );
    }

    public function show(Request $request, string $category, string $slug): View|Response
    {
        $path = self::AREA."/{$category}/{$slug}";
        $page = $this->repository->find($path);

        abort_unless($page instanceof DocPage, 404);

        return $this->responder->respond(
            $request,
            fn (): View => view('cloud::help.article', [
                'page' => $page,
                'category' => $this->repository->findCategory(self::AREA."/{$category}"),
                'body' => ($this->renderMarkdown)($page->body),
                'headings' => $this->headingAnchors->headings($page->body),
                'related' => $this->resolveRelated($page),
                'nav' => $this->navigation->forArea(self::AREA),
                'currentPath' => $page->path,
                'robots' => $page->staleTranslation ? DocAlternates::STALE_ROBOTS : null,
                'alternates' => DocAlternates::for($page->path),
            ]),
            fn (): string => $this->markdown->page($page),
            $page->staleTranslation,
        );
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

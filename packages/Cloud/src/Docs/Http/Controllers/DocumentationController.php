<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Docs\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Relaticle\Cloud\Docs\Support\DocAlternates;
use Relaticle\Cloud\Docs\Support\DocResponder;
use Relaticle\Cloud\Docs\Support\DocsHub;
use Relaticle\Cloud\Docs\Support\DocsNavigation;
use Relaticle\Cloud\Docs\Support\LlmsTxt;
use Relaticle\Cloud\Docs\Support\RenderDocMarkdown;
use Relaticle\Documentation\Support\DocMarkdown;
use Relaticle\Documentation\Support\DocPage;
use Relaticle\Documentation\Support\DocsRepository;
use Relaticle\Documentation\Support\DocUrl;
use Relaticle\Documentation\Support\HeadingAnchors;

final readonly class DocumentationController
{
    public const array MOVED = [
        'laravel-agent-kit' => 'mcp/laravel-agent-kit',
    ];

    public function __construct(
        private DocsRepository $repository,
        private RenderDocMarkdown $renderMarkdown,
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
            fn (): View => view('cloud::docs.hub', [
                'nav' => $this->navigation->forArea(DocUrl::DOCS),
                'paths' => $this->hub->paths(),
                'questions' => $this->hub->questions(DocUrl::DOCS),
                'assistantGuide' => $this->hub->assistantGuide(),
                'apiReference' => $this->navigation->apiReference(),
            ]),
            $this->llmsTxt->developers(...),
        );
    }

    public function show(Request $request, string $category): View|Response
    {
        return $this->respond($request, $this->repository->find(DocUrl::DOCS."/{$category}/".DocUrl::OVERVIEW));
    }

    public function page(Request $request, string $category, string $slug): View|Response
    {
        return $this->respond($request, $this->repository->find(DocUrl::DOCS."/{$category}/{$slug}"));
    }

    // The locale prefix comes from DocUrl, which Route::permanentRedirect's literal target cannot carry.
    public function moved(Request $request, string $moved): RedirectResponse
    {
        $suffix = $request->attributes->get('markdown-response.suffix') === true ? '.md' : '';

        return redirect(DocUrl::area(DocUrl::DOCS).'/'.self::MOVED[$moved].$suffix, 301);
    }

    private function respond(Request $request, ?DocPage $page): View|Response
    {
        abort_unless($page instanceof DocPage, 404);

        return $this->responder->respond(
            $request,
            fn (): View => $this->article($page),
            fn (): string => $this->markdown->page($page),
            $page->staleTranslation,
        );
    }

    private function article(DocPage $page): View
    {
        $pages = $this->repository->pagesIn("{$page->area}/{$page->category}")->values();

        $currentIndex = $pages->search(
            fn (DocPage $candidate): bool => $candidate->path === $page->path,
        );

        return view('cloud::docs.article', [
            'page' => $page,
            'category' => $this->repository->findCategory("{$page->area}/{$page->category}"),
            'body' => ($this->renderMarkdown)($page->body, $page->staleTranslation),
            'headings' => $this->headingAnchors->headings($page->body),
            'previous' => $currentIndex !== false && $currentIndex > 0 ? $pages->get($currentIndex - 1) : null,
            'next' => $currentIndex !== false && $currentIndex < $pages->count() - 1 ? $pages->get($currentIndex + 1) : null,
            'nav' => $this->navigation->forArea(DocUrl::DOCS),
            'currentPath' => $page->path,
            'robots' => $page->staleTranslation ? DocAlternates::STALE_ROBOTS : null,
            'alternates' => DocAlternates::for($page->path),
        ]);
    }
}

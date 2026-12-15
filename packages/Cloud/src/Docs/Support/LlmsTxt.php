<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Docs\Support;

use App\Enums\WorkspaceCapability;
use App\Support\Locales;
use Illuminate\Support\Facades\Route;
use Relaticle\Cloud\Marketing\Enums\ConnectableAssistant;
use Relaticle\Cloud\Marketing\Support\CompetitorFacts;
use Relaticle\Cloud\Marketing\Support\LocalizedUrl;
use Relaticle\Documentation\Facts\DocFacts;
use Relaticle\Documentation\Support\DocCategory;
use Relaticle\Documentation\Support\DocPage;
use Relaticle\Documentation\Support\DocsRepository;
use Relaticle\Documentation\Support\DocUrl;
use Relaticle\Ink\Models\Post;

final readonly class LlmsTxt
{
    // The blog is the one section that grows with the database, on an uncached route whose audience is crawlers.
    private const int BLOG_LIMIT = 50;

    public function __construct(
        private DocsRepository $repository,
        private DocsNavigation $navigation,
        private DocFacts $facts,
    ) {}

    public function root(): string
    {
        return $this->inEnglish(fn (): array => [
            ...$this->header(config()->string('app.name'), __('Open-source, self-hosted CRM with Rela, the built-in AI assistant, and an MCP server for external AI agents.')),
            ...$this->section(__('When to use Relaticle'), $this->whenToUseEntries()),
            ...$this->section(__('Documentation'), $this->areaEntries()),
            ...$this->section(__('Product'), $this->productEntries()),
            ...$this->section(__('Comparisons & Alternatives'), $this->comparisonEntries()),
            ...$this->section(__('Company'), [$this->entry(
                __('Press Kit & Facts'),
                route('press'),
                __('Founding date, license, GitHub stars, pricing, tech stack, and product screenshots.'),
            )]),
            ...$this->section(__('Blog'), $this->blogEntries()),
        ]);
    }

    public function help(): string
    {
        return $this->inEnglish(fn (): array => [
            ...$this->header(
                __(':name help center', ['name' => config()->string('app.name')]),
                __('Every help center article for people who use Relaticle, grouped by category. Each link points at the page\'s Markdown. Remove .md for the HTML page.'),
            ),
            '',
            $this->entry(DocUrl::areaTitle(DocUrl::HELP), DocUrl::area(DocUrl::HELP).'.md', __('The help center home, with every category.')),
            ...$this->areaSections(DocUrl::HELP),
        ]);
    }

    public function developers(): string
    {
        return $this->inEnglish(fn (): array => [
            ...$this->header(
                __(':name developer documentation', ['name' => config()->string('app.name')]),
                __('Every developer guide for self-hosting, the REST API, the MCP server, and contributing, plus the API reference and the OpenAPI spec. Each link points at the page\'s Markdown. Remove .md for the HTML page.'),
            ),
            '',
            $this->entry(DocUrl::areaTitle(DocUrl::DOCS), DocUrl::area(DocUrl::DOCS).'.md', __('The developer documentation home, with every guide.')),
            ...$this->areaSections(DocUrl::DOCS),
            ...$this->section(__('API and MCP'), $this->apiEntries()),
        ]);
    }

    /** @return list<string> */
    private function apiEntries(): array
    {
        $apiReference = $this->navigation->apiReference();

        return [
            $this->entry($apiReference['title'], $apiReference['url'], $apiReference['description']),
            $this->entry(__('OpenAPI Specification'), route('openapi.json'), __('Machine-readable OpenAPI 3.1 spec for the REST API, also available as YAML at /openapi.yaml.')),
            $this->entry(__('MCP Endpoint'), url()->getMcpUrl(), __('Streamable HTTP MCP server with OAuth; connect it from Claude, ChatGPT, or any MCP client.')),
            ...$this->docsMcpEntries(),
        ];
    }

    /** @return list<string> */
    private function docsMcpEntries(): array
    {
        $url = config('documentation.mcp_url');

        if (! is_string($url) || $url === '') {
            return [];
        }

        return [$this->entry(
            __('Docs MCP Server'),
            $url,
            __('Public, read-only MCP server for these docs: search and read every help and developer page without signing in. It holds no workspace data, so CRM records need the authenticated MCP server.'),
        )];
    }

    /** @param  callable(): list<string>  $lines */
    private function inEnglish(callable $lines): string
    {
        return Locales::within(LocalizedUrl::DEFAULT_LOCALE, fn (): string => implode("\n", $lines())."\n");
    }

    /** @return list<string> */
    private function header(string $title, string $summary): array
    {
        return ['# '.$title, '', '> '.$summary];
    }

    /**
     * @param  list<string>  $entries
     * @return list<string>
     */
    private function section(string $title, array $entries): array
    {
        return $entries === [] ? [] : ['', '## '.$title, '', ...$entries];
    }

    private function entry(string $title, string $url, string $description): string
    {
        return sprintf('- [%s](%s): %s', $title, $url, $description);
    }

    /** @return list<string> */
    private function areaSections(string $area): array
    {
        $lines = [];

        foreach ($this->repository->categories() as $category) {
            if ($category->area === $area) {
                array_push($lines, ...$this->section($category->title, $this->categoryEntries($category)));
            }
        }

        return $lines;
    }

    /** @return list<string> */
    private function categoryEntries(DocCategory $category): array
    {
        $pages = array_values($this->repository->pagesIn($category->path)
            ->map(fn (DocPage $page): string => $this->entry($page->title, DocUrl::markdown($page), $page->description))
            ->all());

        if ($pages === [] || $category->area !== DocUrl::HELP) {
            return $pages;
        }

        return [$this->entry($category->title, DocUrl::markdown($category), $category->description), ...$pages];
    }

    /** @return list<string> */
    private function whenToUseEntries(): array
    {
        return [
            __('Use Relaticle when an agent needs to read or change CRM records: companies, people, opportunities, tasks, notes, and per-workspace custom attributes.'),
            '',
            '- '.__('Good fits: logging a lead or meeting, moving an opportunity between pipeline stages, listing open tasks for a person, updating a person\'s details, attaching a note to a company.'),
            '- '.$this->facts->expand('{{ fact:mcp.email }}'),
            '- '.__('Not a fit: reading synced meetings, marketing automation, or invoicing.'),
            '- '.__('How to call it: the REST API at :api with a Bearer access token created under Access Tokens in the avatar menu (abilities: :abilities), or the MCP server at :mcp over OAuth.', [
                'api' => url()->getApiUrl('v1'),
                'abilities' => implode(', ', WorkspaceCapability::tokenPermissions(WorkspaceCapability::forOwner())),
                'mcp' => url()->getMcpUrl(),
            ]),
            '- '.__('Every write is scoped to one workspace; the token or OAuth grant decides which one.'),
        ];
    }

    /** @return list<string> */
    private function areaEntries(): array
    {
        return [
            $this->entry(DocUrl::areaTitle(DocUrl::HELP), DocUrl::llmsTxt(DocUrl::HELP), __('Every help center article for people who use Relaticle, grouped by category.')),
            $this->entry(DocUrl::areaTitle(DocUrl::DOCS), DocUrl::llmsTxt(DocUrl::DOCS), __('Every developer guide, plus the API reference, the OpenAPI spec, and the MCP endpoint.')),
            ...$this->docsMcpEntries(),
        ];
    }

    /** @return list<string> */
    private function productEntries(): array
    {
        return [
            $this->entry(
                __(':name, the AI Assistant', ['name' => config()->string('chat.assistant_name')]),
                route('ai'),
                __('What the built-in AI assistant does, the approval flow, model choice, and MCP access.'),
            ),
            $this->entry(
                __('Self-Hosted CRM'),
                route('selfHosted'),
                __('Run Relaticle on your own server with Docker Compose, AGPL-3.0, and local AI via Ollama.'),
            ),
            ...array_map(
                fn (ConnectableAssistant $assistant): string => $this->entry(
                    __('Relaticle for :name', ['name' => $assistant->label()]),
                    route($assistant->routeName()),
                    $assistant->connectSummary(),
                ),
                ConnectableAssistant::cases(),
            ),
            $this->entry(
                __('Security'),
                route('security'),
                __('Account and workspace protection, what the AI sees, the service providers, and how to export or delete data.'),
            ),
        ];
    }

    /** @return list<string> */
    private function comparisonEntries(): array
    {
        $facts = CompetitorFacts::all();
        $entries = [];

        /** @var array<int, string> $compare */
        $compare = config('comparisons.compare', []);

        foreach ($compare as $slug) {
            $entries[] = $this->entry(
                __('Relaticle vs :name', ['name' => $facts[$slug]['name']]),
                route('compare.show', ['competitor' => $slug]),
                __('License, pricing, GitHub activity, tech stack, and AI/MCP support compared with dated, sourced facts.'),
            );
        }

        /** @var array<int, string> $alternatives */
        $alternatives = config('comparisons.alternatives', []);

        foreach ($alternatives as $slug) {
            $entries[] = $this->entry(
                __(':name Alternative', ['name' => $facts[$slug]['name']]),
                route('alternatives.show', ['competitor' => $slug]),
                __('Why teams switch from :name to an open-source, self-hosted CRM, with the CSV migration path.', ['name' => $facts[$slug]['name']]),
            );
        }

        return $entries;
    }

    /** @return list<string> */
    private function blogEntries(): array
    {
        if (! Route::has('blog.index')) {
            return [];
        }

        $entries = [$this->entry(
            __('Engineering Blog'),
            route('blog.index'),
            __('Engineering posts on building an open-source, AI-native CRM.'),
        )];

        $posts = Post::query()
            ->published()
            ->inLocale(LocalizedUrl::DEFAULT_LOCALE)
            ->latest('published_at')
            ->limit(self::BLOG_LIMIT)
            ->toBase()
            ->get(['title', 'slug', 'excerpt']);

        foreach ($posts as $post) {
            $entries[] = $this->entry((string) $post->title, route('blog.show', ['slug' => $post->slug]), (string) $post->excerpt);
        }

        return $entries;
    }
}

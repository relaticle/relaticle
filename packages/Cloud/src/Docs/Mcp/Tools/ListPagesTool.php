<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Docs\Mcp\Tools;

use App\Support\Locales;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Relaticle\Cloud\Marketing\Support\LocalizedUrl;
use Relaticle\Documentation\Support\DocPage;
use Relaticle\Documentation\Support\DocsRepository;
use Relaticle\Documentation\Support\DocUrl;

#[Name('list_pages')]
#[Title('List the Relaticle docs pages')]
#[Description('List every page of Relaticle\'s documentation with its title, one-line description, public URL and content path, in the language set by locale. Set area to "help" for the help center for people who use the app (companies, people (contacts), opportunities (deals), custom attributes (custom fields), workspace settings and Rela, the built-in AI assistant), or to "docs" for the developer guides (REST API, MCP server, self-hosting); leave it out for both. Use it to browse what exists or to find a page that search_docs missed, then call read_page with its URL.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
final class ListPagesTool extends Tool
{
    public function __construct(private readonly DocsRepository $repository) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'area' => $schema->string()->enum([DocUrl::HELP, DocUrl::DOCS]),
            'locale' => $schema->string()->enum(config('app.available_locales'))->default(LocalizedUrl::DEFAULT_LOCALE),
        ];
    }

    public function handle(Request $request): ResponseFactory
    {
        $validated = $request->validate([
            'area' => ['sometimes', 'string', Rule::in([DocUrl::HELP, DocUrl::DOCS])],
            'locale' => ['sometimes', 'string', Rule::in(config('app.available_locales'))],
        ]);

        $locale = $validated['locale'] ?? LocalizedUrl::DEFAULT_LOCALE;
        $area = $validated['area'] ?? null;

        return Response::structured(['pages' => Locales::within($locale, fn (): array => $this->repository->pages($locale)
            ->filter(fn (DocPage $page): bool => $area === null || $page->area === $area)
            ->map(fn (DocPage $page): array => [
                'title' => $page->title,
                'description' => $page->description,
                'url' => DocUrl::page($page),
                'path' => $page->path,
            ])
            ->values()
            ->all())]);
    }
}

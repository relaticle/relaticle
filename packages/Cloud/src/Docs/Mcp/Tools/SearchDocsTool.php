<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Docs\Mcp\Tools;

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
use Relaticle\Documentation\Events\DocsSearchMissed;
use Relaticle\Documentation\Queries\DocsSearchQuery;

#[Name('search_docs')]
#[Title('Search the Relaticle docs')]
#[Description('Search Relaticle\'s help center and developer guides. Pass the question as keywords in query, such as "import csv duplicates". Returns up to limit sections (default '.DocsSearchQuery::DEFAULT_RESULTS.', at most '.DocsSearchQuery::MAX_RESULTS.'), each with its page title, section heading, area, public URL and the section text as Markdown. locale picks the language; a page not yet translated is answered in English. Use it first for any question about using Relaticle or building on it: companies, people (contacts), opportunities (deals), tasks and notes, custom attributes (custom fields), importing, workspace members and roles, Rela, the built-in AI assistant, the REST API, the MCP server, rate limits and self-hosting. Call read_page with a result\'s URL to read the whole page, and cite the URL in your answer.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
final class SearchDocsTool extends Tool
{
    public function __construct(private readonly DocsSearchQuery $query) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->required(),
            'limit' => $schema->integer()->min(1)->max(DocsSearchQuery::MAX_RESULTS)->default(DocsSearchQuery::DEFAULT_RESULTS),
            'locale' => $schema->string()->enum(config('app.available_locales'))->default(LocalizedUrl::DEFAULT_LOCALE),
        ];
    }

    public function handle(Request $request): ResponseFactory
    {
        $validated = $request->validate([
            'query' => ['required', 'string', 'max:255'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:'.DocsSearchQuery::MAX_RESULTS],
            'locale' => ['sometimes', 'string', Rule::in(config('app.available_locales'))],
        ]);

        $locale = $validated['locale'] ?? LocalizedUrl::DEFAULT_LOCALE;
        $results = $this->query->search(
            $validated['query'],
            (int) ($validated['limit'] ?? DocsSearchQuery::DEFAULT_RESULTS),
            $locale,
        );

        if ($results === []) {
            event(new DocsSearchMissed($validated['query'], 'mcp', $locale));
        }

        return Response::structured(['results' => $results]);
    }
}

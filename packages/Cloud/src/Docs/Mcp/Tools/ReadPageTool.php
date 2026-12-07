<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Docs\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Relaticle\Cloud\Docs\Queries\DocMarkdownQuery;
use Relaticle\Cloud\Marketing\Support\LocalizedUrl;

#[Name('read_page')]
#[Title('Read a Relaticle docs page')]
#[Description('Read one page of Relaticle\'s help center or developer guides as Markdown: its title, summary, last update and full text, with absolute links. Pass in path a URL from search_docs or list_pages, with or without the host, such as /de/help/import/prepare-your-csv, or a content path from list_pages, such as help/import/prepare-your-csv. A URL keeps the language it names; locale sets the language of a content path. Use it when a search result is not enough to answer, or to follow a link from another page.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
final class ReadPageTool extends Tool
{
    public function __construct(private readonly DocMarkdownQuery $markdown) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'path' => $schema->string()->required(),
            'locale' => $schema->string()->enum(config('app.available_locales'))->default(LocalizedUrl::DEFAULT_LOCALE),
        ];
    }

    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'path' => ['required', 'string', 'max:500'],
            'locale' => ['sometimes', 'string', Rule::in(config('app.available_locales'))],
        ]);

        $markdown = $this->markdown->find($validated['path'], $validated['locale'] ?? LocalizedUrl::DEFAULT_LOCALE);

        return $markdown === null
            ? Response::error(self::notFound($validated['path']))
            : Response::text($markdown);
    }

    public static function notFound(string $path): string
    {
        return "No documentation page at [{$path}]. Call list_pages for every page with its URL and content path, or search_docs to find one.";
    }
}

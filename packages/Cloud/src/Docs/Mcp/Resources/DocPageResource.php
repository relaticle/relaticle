<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Docs\Mcp\Resources;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\MimeType;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Contracts\HasUriTemplate;
use Laravel\Mcp\Server\Resource;
use Laravel\Mcp\Support\UriTemplate;
use Relaticle\Cloud\Docs\Mcp\Tools\ReadPageTool;
use Relaticle\Cloud\Docs\Queries\DocMarkdownQuery;
use Relaticle\Cloud\Marketing\Support\LocalizedUrl;

#[Name('doc_page')]
#[Title('Relaticle docs page')]
#[Description('One page of Relaticle\'s help center or developer guides as Markdown, the same text read_page returns. {locale} is en, de, es or fr. {path} is the page\'s content path from list_pages, percent-encoded as one segment: docs://en/help%2Fimport%2Fprepare-your-csv.')]
#[MimeType('text/markdown')]
final class DocPageResource extends Resource implements HasUriTemplate
{
    public function __construct(private readonly DocMarkdownQuery $markdown) {}

    public function uriTemplate(): UriTemplate
    {
        return new UriTemplate('docs://{locale}/{path}');
    }

    public function handle(Request $request): Response
    {
        $locale = (string) $request->string('locale');
        $path = rawurldecode((string) $request->string('path'));

        $markdown = in_array($locale, LocalizedUrl::locales(), true) ? $this->markdown->find(ltrim($path, '/'), $locale) : null;

        return $markdown === null
            ? Response::error(ReadPageTool::notFound("docs://{$locale}/{$path}"))
            : Response::text($markdown);
    }
}

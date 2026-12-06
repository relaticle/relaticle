<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Docs\Mcp;

use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;
use Laravel\Mcp\Server\Tool;
use Relaticle\Cloud\Docs\Mcp\Resources\DocPageResource;
use Relaticle\Cloud\Docs\Mcp\Tools\ListPagesTool;
use Relaticle\Cloud\Docs\Mcp\Tools\ReadPageTool;
use Relaticle\Cloud\Docs\Mcp\Tools\SearchDocsTool;

#[Name('Relaticle docs')]
#[Version('1.0.0')]
#[Instructions('Read-only Relaticle documentation: the help center for people who use the CRM and the developer guides for the REST API, the MCP server and self-hosting. Find answers with search_docs, read a whole page with read_page, and browse with list_pages. Every page has a public URL; cite it. This server holds no workspace data and cannot change anything. It is not the authenticated Relaticle CRM MCP server, which is the only way to read and write companies, people, opportunities, tasks and notes. Call read_page with docs/mcp/overview for that server\'s URL and setup.')]
final class DocsServer extends Server
{
    /** @var array<int, class-string<Tool>> */
    protected array $tools = [
        SearchDocsTool::class,
        ReadPageTool::class,
        ListPagesTool::class,
    ];

    /** @var array<int, class-string<Server\Resource>> */
    protected array $resources = [
        DocPageResource::class,
    ];
}

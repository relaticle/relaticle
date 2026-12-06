<?php

declare(strict_types=1);

use Laravel\Mcp\Facades\Mcp;
use Relaticle\Cloud\Docs\Mcp\DocsServer;
use Relaticle\Cloud\Docs\Support\DocsMcpLinks;

Mcp::web('/'.DocsMcpLinks::PATH, DocsServer::class)->middleware('throttle:docs-mcp');

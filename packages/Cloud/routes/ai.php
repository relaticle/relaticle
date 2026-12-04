<?php

declare(strict_types=1);

use Laravel\Mcp\Facades\Mcp;
use Relaticle\Cloud\Docs\Mcp\DocsServer;

Mcp::web('/docs-mcp', DocsServer::class)->middleware('throttle:docs-mcp');

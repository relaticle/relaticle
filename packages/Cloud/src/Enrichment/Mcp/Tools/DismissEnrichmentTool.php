<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Enrichment\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Relaticle\Cloud\Enrichment\Enums\EnrichmentOperation;

#[Title('Dismiss Enrichment')]
#[Description('Dismiss an enrichment when the user declines the lookup or rejects all suggestions. This leaves the person unchanged.')]
final class DismissEnrichmentTool extends BaseEnrichmentTool
{
    protected function operation(): EnrichmentOperation
    {
        return EnrichmentOperation::Dismiss;
    }
}

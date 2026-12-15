<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Enrichment;

use App\Mcp\Tools\Concerns\HandlesEnrichment;
use App\Mcp\Tools\Concerns\HasExplicitToolAnnotations;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Relaticle\Enrichment\Enums\EnrichmentOperation;

#[Title('Dismiss Enrichment')]
#[Description('Dismiss an enrichment when the user declines the lookup or rejects all suggestions. This leaves the person unchanged.')]
final class DismissEnrichmentTool extends Tool
{
    use HandlesEnrichment;
    use HasExplicitToolAnnotations;

    protected function operation(): EnrichmentOperation
    {
        return EnrichmentOperation::Dismiss;
    }
}

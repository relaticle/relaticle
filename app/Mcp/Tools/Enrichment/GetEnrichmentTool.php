<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Enrichment;

use App\Mcp\Tools\Concerns\HandlesEnrichment;
use App\Mcp\Tools\Concerns\HasReadOnlyToolAnnotations;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Relaticle\Enrichment\Enums\EnrichmentOperation;

#[Title('Get Enrichment')]
#[Description('Recover the status and available suggestions for an existing enrichment without repeating the lookup. Ask the user to choose a suggestion before saving it.')]
final class GetEnrichmentTool extends Tool
{
    use HandlesEnrichment;
    use HasReadOnlyToolAnnotations;

    protected function operation(): EnrichmentOperation
    {
        return EnrichmentOperation::Get;
    }
}

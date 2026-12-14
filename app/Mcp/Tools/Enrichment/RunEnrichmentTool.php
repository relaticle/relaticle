<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Enrichment;

use App\Mcp\Tools\Concerns\HandlesEnrichment;
use App\Mcp\Tools\Concerns\HasExplicitToolAnnotations;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Relaticle\Enrichment\Enums\EnrichmentOperation;

#[Title('Run Enrichment')]
#[Description('Run one paid lookup only after the user confirms an independent source outside synced email and calendars and agrees to share the previewed details. Show the evidence and ask the user to choose a suggestion before calling apply-enrichment-tool. If the response is lost, use get-enrichment-tool instead of running again.')]
final class RunEnrichmentTool extends Tool
{
    use HandlesEnrichment;
    use HasExplicitToolAnnotations;

    protected function operation(): EnrichmentOperation
    {
        return EnrichmentOperation::Run;
    }

    protected function openWorldHint(): bool
    {
        return true;
    }
}

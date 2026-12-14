<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Enrichment\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Relaticle\Cloud\Enrichment\Enums\EnrichmentOperation;

#[Title('Run Enrichment')]
#[Description('Run a lookup only after the user confirms sharing the previewed data with the listed recipients and using one paid lookup. This returns suggestions without saving them. Show the evidence and ask the user to choose a suggestion before calling apply-enrichment-tool. If the response is lost, use get-enrichment-tool instead of running again.')]
final class RunEnrichmentTool extends BaseEnrichmentTool
{
    protected function operation(): EnrichmentOperation
    {
        return EnrichmentOperation::Run;
    }

    protected function openWorldHint(): bool
    {
        return true;
    }
}

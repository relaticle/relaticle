<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Enrichment;

use App\Mcp\Tools\Concerns\HandlesEnrichment;
use App\Mcp\Tools\Concerns\HasExplicitToolAnnotations;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Relaticle\Enrichment\Enums\EnrichmentOperation;

#[Title('Run Enrichment')]
#[Description('Queue one paid lookup per enrichment only after the user confirms an independent source outside synced email and calendars and agrees to share the previewed details. It runs enrichments that are pending, failed or expired and leaves the rest alone, so a repeated call never pays twice. Read the result with get-enrichment-tool or list-enrichments-tool, show the evidence and ask the user to choose before calling apply-enrichment-tool.')]
final class RunEnrichmentTool extends Tool
{
    use HandlesEnrichment {
        schema as private idsSchema;
    }
    use HasExplicitToolAnnotations;

    protected function operation(): EnrichmentOperation
    {
        return EnrichmentOperation::Run;
    }

    protected function openWorldHint(): bool
    {
        return true;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            ...$this->idsSchema($schema),
            'again' => $schema->boolean()->description(__('enrichment::enrichment.again_argument')),
        ];
    }
}

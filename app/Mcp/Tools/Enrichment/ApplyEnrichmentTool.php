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

#[Title('Apply Enrichment')]
#[Description('Save the LinkedIn URL to the person only after the user explicitly selects that suggestion. Never select automatically, even for a single match. If the user rejects all suggestions, use dismiss-enrichment-tool instead.')]
final class ApplyEnrichmentTool extends Tool
{
    use HandlesEnrichment {
        schema as private requestIdSchema;
    }
    use HasExplicitToolAnnotations;

    protected function operation(): EnrichmentOperation
    {
        return EnrichmentOperation::Apply;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            ...$this->requestIdSchema($schema),
            'suggestion_id' => $schema->string()->format('uuid')->description(__('enrichment::enrichment.suggestion_id'))->required(),
        ];
    }
}

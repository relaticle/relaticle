<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Enrichment;

use App\Mcp\Tools\Concerns\HandlesEnrichment;
use App\Mcp\Tools\Concerns\HasExplicitToolAnnotations;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Relaticle\Enrichment\Actions\RequestEnrichments;
use Relaticle\Enrichment\Enums\EnrichmentOperation;

#[Title('Apply Enrichment')]
#[Description('Save a candidate\'s LinkedIn URL to its person only after the user explicitly chooses that candidate. Never choose for the user, even when a review holds a single candidate. If the user rejects every candidate, use dismiss-enrichment-tool instead.')]
final class ApplyEnrichmentTool extends Tool
{
    use HandlesEnrichment;
    use HasExplicitToolAnnotations;

    protected function operation(): EnrichmentOperation
    {
        return EnrichmentOperation::Apply;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'items' => $schema->array()->items($schema->object([
                'id' => $schema->string()->description(__('enrichment::enrichment.row_id'))->required(),
                'candidate_id' => $schema->string()->format('uuid')->description(__('enrichment::enrichment.candidate_id')),
            ]))->min(1)->max(RequestEnrichments::MAX_ITEMS)->required(),
        ];
    }
}

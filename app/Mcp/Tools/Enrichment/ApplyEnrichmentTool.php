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
use Relaticle\Enrichment\Enums\EnrichmentKind;
use Relaticle\Enrichment\Enums\EnrichmentOperation;

#[Title('Apply Enrichment')]
#[Description('Save the fields a review holds for its person (LinkedIn URL, job title, name, company) only after the user explicitly chooses that candidate. Never choose for the user, even when a review holds a single candidate. If the user rejects every candidate, use dismiss-enrichment-tool instead.')]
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
                'fields' => $schema->array()->items($schema->string()->enum(EnrichmentKind::targets()))->description(__('enrichment::enrichment.fields_argument')),
                'company' => $schema->object([
                    'action' => $schema->string()->enum(['create', 'link', 'none'])->required(),
                    'id' => $schema->string()->description(__('enrichment::enrichment.company_id')),
                ])->description(__('enrichment::enrichment.company_argument')),
            ]))->min(1)->max(RequestEnrichments::MAX_ITEMS)->required(),
        ];
    }
}

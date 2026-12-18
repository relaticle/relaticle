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

#[Title('Request Enrichment')]
#[Description('Preview a lookup for up to 50 records without sending data, spending money or changing a record: people.linkedin finds a person\'s LinkedIn profile, companies.profile fills a company from its domain or LinkedIn page. Each item carries its own enrichment or error code. Show the full disclosure including the notice, inputs, recipients and cost ceiling. Ask whether the user has an independent source for those details and wants to share them for one paid lookup per record.')]
final class RequestEnrichmentTool extends Tool
{
    use HandlesEnrichment;
    use HasExplicitToolAnnotations;

    protected function operation(): EnrichmentOperation
    {
        return EnrichmentOperation::Request;
    }

    protected function destructiveHint(): bool
    {
        return false;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'kind' => $schema->string()->enum(array_column(EnrichmentKind::lookups(), 'value'))->required(),
            'record_ids' => $schema->array()->items($schema->string())->min(1)->max(RequestEnrichments::MAX_ITEMS)
                ->description(__('enrichment::enrichment.record_ids'))->required(),
        ];
    }
}

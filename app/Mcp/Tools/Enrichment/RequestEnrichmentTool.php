<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Enrichment;

use App\Mcp\Tools\Concerns\HandlesEnrichment;
use App\Mcp\Tools\Concerns\HasExplicitToolAnnotations;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Relaticle\Enrichment\Enums\EnrichmentKind;
use Relaticle\Enrichment\Enums\EnrichmentOperation;

#[Title('Request Enrichment')]
#[Description('Preview a LinkedIn lookup without sending data, spending money or changing the record. Show the full disclosure including the notice, inputs and recipients. Ask whether the user has an independent source for those details and wants to share them for one paid lookup.')]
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
            'kind' => $schema->string()->enum(EnrichmentKind::class)->required(),
            'record_id' => $schema->string()->description(__('enrichment::enrichment.record_id'))->required(),
        ];
    }
}

<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Enrichment\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Relaticle\Cloud\Enrichment\Enums\EnrichmentKind;
use Relaticle\Cloud\Enrichment\Enums\EnrichmentOperation;

#[Title('Request Enrichment')]
#[Description('Preview a LinkedIn lookup without sending data, spending money or changing the record. Show the full disclosure including the notice, inputs and recipients. Ask whether the user has an independent source for those details and wants to share them for one paid lookup.')]
final class RequestEnrichmentTool extends BaseEnrichmentTool
{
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
            'record_id' => $schema->string()->description(__('cloud::enrichment.record_id'))->required(),
        ];
    }
}

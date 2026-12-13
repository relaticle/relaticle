<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Enrichment\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Relaticle\Cloud\Enrichment\Enums\EnrichmentKind;
use Relaticle\Cloud\Enrichment\Enums\EnrichmentOperation;

#[Title('Request Enrichment')]
#[Description('Preview a LinkedIn lookup for a person without sending data, spending money or changing the record. Show the user the data, recipients and monthly limit in disclosure. Ask them to confirm sharing that data and using one paid lookup before calling run-enrichment-tool.')]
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

<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Enrichment\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Relaticle\Cloud\Enrichment\Enums\EnrichmentOperation;

#[Title('Apply Enrichment')]
#[Description('Save the LinkedIn URL to the person only after the user explicitly selects that suggestion. Never select automatically, even for a single match. If the user rejects all suggestions, use dismiss-enrichment-tool instead.')]
final class ApplyEnrichmentTool extends BaseEnrichmentTool
{
    protected function operation(): EnrichmentOperation
    {
        return EnrichmentOperation::Apply;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            ...parent::schema($schema),
            'suggestion_id' => $schema->string()->format('uuid')->description(__('cloud::enrichment.suggestion_id'))->required(),
        ];
    }
}

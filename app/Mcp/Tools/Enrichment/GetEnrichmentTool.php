<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Enrichment;

use App\Mcp\Tools\Concerns\HandlesEnrichment;
use App\Mcp\Tools\Concerns\HasReadOnlyToolAnnotations;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Relaticle\Enrichment\Enums\EnrichmentOperation;

#[Title('Get Enrichment')]
#[Description('Read the status of one enrichment, its disclosure while a lookup can run, and its candidates while a review waits. This never repeats a lookup. Ask the user to choose a candidate before saving it.')]
final class GetEnrichmentTool extends Tool
{
    use HandlesEnrichment;
    use HasReadOnlyToolAnnotations;

    protected function operation(): EnrichmentOperation
    {
        return EnrichmentOperation::Get;
    }

    public function schema(JsonSchema $schema): array
    {
        return ['id' => $schema->string()->description(__('enrichment::enrichment.row_id'))->required()];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return $this->itemSchema($schema);
    }
}

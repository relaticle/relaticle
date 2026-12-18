<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Enrichment;

use App\Mcp\Tools\Concerns\HandlesEnrichment;
use App\Mcp\Tools\Concerns\HasReadOnlyToolAnnotations;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Relaticle\Enrichment\Enums\EnrichmentKind;
use Relaticle\Enrichment\Enums\EnrichmentOperation;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Queries\EnrichmentsQuery;

#[Title('List Enrichments')]
#[Description('List the workspace\'s enrichments, newest first. Filter by status "review" to find the lookups that wait for the user to choose a candidate. This never repeats a lookup.')]
final class ListEnrichmentsTool extends Tool
{
    use HandlesEnrichment {
        outputSchema as private itemsSchema;
    }
    use HasReadOnlyToolAnnotations;

    protected function operation(): EnrichmentOperation
    {
        return EnrichmentOperation::List;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'status' => $schema->string()->enum(EnrichmentStatus::class),
            'kind' => $schema->string()->enum(array_column(EnrichmentKind::lookups(), 'value')),
            'per_page' => $schema->integer()->min(1)->max(EnrichmentsQuery::MAX_PER_PAGE)->default(25),
            'page' => $schema->integer()->min(1)->default(1),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            ...$this->itemsSchema($schema),
            'page' => $schema->integer()->required(),
            'per_page' => $schema->integer()->required(),
            'total' => $schema->integer()->required(),
            'has_more' => $schema->boolean()->required(),
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Concerns;

use App\Enums\CreationSource;
use App\Models\User;
use DomainException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Override;
use Relaticle\Enrichment\Actions\HandleEnrichment;
use Relaticle\Enrichment\Actions\RequestEnrichments;
use Relaticle\Enrichment\EnrichmentAccess;
use Relaticle\Enrichment\Enums\EnrichmentOperation;

trait HandlesEnrichment
{
    abstract protected function operation(): EnrichmentOperation;

    public function shouldRegister(): bool
    {
        return $this->authorizedUser() instanceof User;
    }

    private function authorizedUser(): ?User
    {
        $user = auth()->user();

        return $user instanceof User && EnrichmentAccess::allowed($user) ? $user : null;
    }

    #[Override]
    public function toArray(): array
    {
        $definition = parent::toArray();
        $definition['inputSchema']['additionalProperties'] = false;

        return $definition;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'ids' => $schema->array()->items($schema->string())->min(1)->max(RequestEnrichments::MAX_ITEMS)
                ->description(__('enrichment::enrichment.ids'))->required(),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return ['items' => $schema->array()->items($schema->object($this->itemSchema($schema)))->required()];
    }

    /** @return array<string, Type> */
    protected function itemSchema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string(),
            'kind' => $schema->string(),
            'record_id' => $schema->string(),
            'status' => $schema->string(),
            'error' => $schema->string(),
            'disclosure' => $schema->object([
                'notice' => $schema->string()->required(),
                'emails' => $schema->array()->items($schema->string()),
                'linkedin' => $schema->string(),
                'name' => $schema->string(),
                'company' => $schema->string(),
                'recipients' => $schema->array()->items($schema->string())->required(),
                'ceiling_micro' => $schema->integer()->required(),
                'credits' => $schema->integer()->required(),
                'monthly_limit' => $schema->integer()->required(),
            ]),
            'candidates' => $schema->array()->items($schema->object([
                'id' => $schema->string()->required(),
                'values' => $schema->object()->required(),
                'profile' => $schema->object()->required(),
                'evidence' => $schema->array()->items($schema->string())->required(),
            ])),
        ];
    }

    public function handle(Request $request, HandleEnrichment $handler): Response|ResponseFactory
    {
        $user = $this->authorizedUser();

        if (! $user instanceof User) {
            return Response::error('This connection cannot use enrichment in this workspace.');
        }

        try {
            return Response::structured($handler->execute($user, $this->operation(), $request->all(), CreationSource::MCP));
        } catch (DomainException $exception) {
            return Response::error($exception->getMessage());
        }
    }
}

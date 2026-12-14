<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Enrichment\Mcp\Tools;

use App\Mcp\Tools\Concerns\HasExplicitToolAnnotations;
use App\Models\User;
use DomainException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;
use Override;
use Relaticle\Cloud\Enrichment\Actions\HandleEnrichment;
use Relaticle\Cloud\Enrichment\EnrichmentAccess;
use Relaticle\Cloud\Enrichment\Enums\EnrichmentOperation;

abstract class BaseEnrichmentTool extends Tool
{
    use HasExplicitToolAnnotations;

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
            'id' => $schema->string()->format('uuid')->description(__('cloud::enrichment.request_id'))->required(),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->required(),
            'kind' => $schema->string()->required(),
            'record_id' => $schema->string()->required(),
            'status' => $schema->string()->required(),
            'expires_at' => $schema->string()->required(),
            'disclosure' => $schema->object([
                'notice' => $schema->string()->required(),
                'email' => $schema->string()->required(),
                'name' => $schema->string(),
                'company' => $schema->string(),
                'recipients' => $schema->array()->items($schema->string())->required(),
                'monthly_limit' => $schema->integer()->required(),
            ]),
            'suggestions' => $schema->array()->items($schema->object([
                'id' => $schema->string()->required(),
                'url' => $schema->string()->required(),
                'name' => $schema->string(),
                'title' => $schema->string(),
                'company' => $schema->string(),
                'evidence' => $schema->array()->items($schema->string())->required(),
            ])),
            'error' => $schema->string(),
        ];
    }

    public function handle(Request $request, HandleEnrichment $handler): Response|ResponseFactory
    {
        $user = $this->authorizedUser();

        if (! $user instanceof User) {
            return Response::error('This connection cannot use enrichment in this workspace.');
        }

        try {
            return Response::structured($handler->execute($user, $this->operation(), $request->all()));
        } catch (DomainException $exception) {
            return Response::error($exception->getMessage());
        }
    }
}

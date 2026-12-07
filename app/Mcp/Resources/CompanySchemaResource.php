<?php

declare(strict_types=1);

namespace App\Mcp\Resources;

use App\Enums\CrmEntity;
use App\Mcp\Resources\Contracts\ProvidesEntitySchema;
use App\Mcp\Schema\CustomAttributeSchema;
use App\Models\PersonalAccessToken;
use App\Models\User;
use App\Support\CustomAttributes\CustomAttributeSchemaCache;
use Laravel\Mcp\Enums\CacheScope;
use Laravel\Mcp\Enums\Role;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Annotations\Audience;
use Laravel\Mcp\Server\Annotations\Priority;
use Laravel\Mcp\Server\Attributes\Cacheable;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\MimeType;
use Laravel\Mcp\Server\Attributes\Uri;
use Laravel\Mcp\Server\Resource;

#[Description('Schema for companies including available custom attributes. Read this before creating or updating companies.')]
#[Uri('relaticle://schema/company')]
#[MimeType('application/json')]
#[Cacheable(ttlMs: CustomAttributeSchemaCache::TTL * 1000, scope: CacheScope::Private)]
#[Audience(Role::Assistant)]
#[Priority(0.8)]
final class CompanySchemaResource extends Resource implements ProvidesEntitySchema
{
    public function __construct(private readonly CustomAttributeSchema $schema) {}

    private function entity(): CrmEntity
    {
        return CrmEntity::Company;
    }

    public function shouldRegister(): bool
    {
        $token = auth()->user()?->currentAccessToken();
        if (! $token instanceof PersonalAccessToken) {
            return true;
        }
        if (! $token->getKey()) {
            return true;
        }

        return $token->can('read');
    }

    public function handle(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Response::text(json_encode($this->toSchema($user), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    }

    /** @return array<string, mixed> */
    public function toSchema(User $user): array
    {
        return [
            'entity' => $this->entity()->value,
            'description' => 'Organizations and businesses tracked in the CRM.',
            'fields' => [
                'name' => ['type' => 'string', 'required' => true],
                'account_owner_id' => ['type' => 'string', 'required' => false, 'description' => 'Workspace member ID from whoami.'],
            ],
            'custom_attributes' => $this->schema->fields($user, $this->entity()),
            'filterable_fields' => $this->schema->filterableFields($user, $this->entity()),
            'relationships' => ['creator', 'accountOwner', 'people', 'opportunities', 'tasks', 'notes'],
            'aggregate_includes' => [
                'peopleCount' => 'Count of related people',
                'opportunitiesCount' => 'Count of related opportunities',
                'tasksCount' => 'Count of related tasks',
                'notesCount' => 'Count of related notes',
            ],
            'usage' => CustomAttributeSchema::usage($this->entity()).' Write example: {"name": "Acme", "custom_attributes": {"icp": true}}.',
        ];
    }
}

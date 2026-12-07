<?php

declare(strict_types=1);

namespace App\Mcp\Tools\People;

use App\Actions\People\CreatePeople;
use App\Concerns\OperatesOnCrmEntity;
use App\Enums\CrmEntity;
use App\Http\Resources\V1\PeopleResource;
use App\Mcp\Tools\BaseCreateTool;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;

#[Title('Create Person')]
#[Description('Add a person (contact), optionally linked to their company. Search first so you do not create a duplicate. Field codes and option labels differ per workspace, so call get-crm-schema-tool for people before setting a custom attribute (custom field).')]
final class CreatePeopleTool extends BaseCreateTool
{
    use OperatesOnCrmEntity;

    protected function actionClass(): string
    {
        return CreatePeople::class;
    }

    protected function resourceClass(): string
    {
        return PeopleResource::class;
    }

    protected function entity(): CrmEntity
    {
        return CrmEntity::People;
    }

    protected function entitySchema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('The person\'s full name.')->required(),
            'company_id' => $schema->string()->description('The company this person belongs to.'),
        ];
    }

    protected function entityRules(User $user): array
    {
        $workspaceId = $user->currentWorkspace->getKey();

        return [
            'name' => ['required', 'string', 'max:255'],
            'company_id' => ['sometimes', 'nullable', 'string', Rule::exists('companies', 'id')->where('workspace_id', $workspaceId)],
        ];
    }
}

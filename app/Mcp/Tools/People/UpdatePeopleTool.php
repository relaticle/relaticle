<?php

declare(strict_types=1);

namespace App\Mcp\Tools\People;

use App\Actions\People\UpdatePeople;
use App\Concerns\OperatesOnCrmEntity;
use App\Enums\CrmEntity;
use App\Http\Resources\V1\PeopleResource;
use App\Mcp\Tools\BaseUpdateTool;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;

#[Title('Update Person')]
#[Description('Change fields on one person (contact). Only the fields you pass change, and a custom attribute set to null is cleared. Field codes and option labels differ per workspace, so call get-crm-schema-tool for people before setting a custom attribute (custom field).')]
final class UpdatePeopleTool extends BaseUpdateTool
{
    use OperatesOnCrmEntity;

    protected function entity(): CrmEntity
    {
        return CrmEntity::People;
    }

    protected function actionClass(): string
    {
        return UpdatePeople::class;
    }

    protected function resourceClass(): string
    {
        return PeopleResource::class;
    }

    protected function entitySchema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('The person\'s full name.'),
            'company_id' => $schema->string()->description('The company this person belongs to.'),
        ];
    }

    protected function entityRules(User $user): array
    {
        $workspaceId = $user->currentWorkspace->getKey();

        return [
            'name' => ['sometimes', 'string', 'max:255'],
            'company_id' => ['sometimes', 'nullable', 'string', Rule::exists('companies', 'id')->where('workspace_id', $workspaceId)],
        ];
    }
}

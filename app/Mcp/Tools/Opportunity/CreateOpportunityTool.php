<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Opportunity;

use App\Actions\Opportunity\CreateOpportunity;
use App\Concerns\OperatesOnCrmEntity;
use App\Enums\CrmEntity;
use App\Http\Resources\V1\OpportunityResource;
use App\Mcp\Tools\BaseCreateTool;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;

#[Title('Create Opportunity')]
#[Description('Add an opportunity (deal), optionally linked to a company and a contact person. Stage, amount and close date are custom attributes. Field codes and option labels differ per workspace, so call get-crm-schema-tool for opportunities before setting a custom attribute (custom field).')]
final class CreateOpportunityTool extends BaseCreateTool
{
    use OperatesOnCrmEntity;

    protected function actionClass(): string
    {
        return CreateOpportunity::class;
    }

    protected function resourceClass(): string
    {
        return OpportunityResource::class;
    }

    protected function entity(): CrmEntity
    {
        return CrmEntity::Opportunity;
    }

    protected function entitySchema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('The opportunity name.')->required(),
            'company_id' => $schema->string()->description('The associated company ID.'),
            'contact_id' => $schema->string()->description('The associated contact (person) ID.'),
        ];
    }

    protected function entityRules(User $user): array
    {
        $workspaceId = $user->currentWorkspace->getKey();

        return [
            'name' => ['required', 'string', 'max:255'],
            'company_id' => ['sometimes', 'nullable', 'string', Rule::exists('companies', 'id')->where('workspace_id', $workspaceId)],
            'contact_id' => ['sometimes', 'nullable', 'string', Rule::exists('people', 'id')->where('workspace_id', $workspaceId)],
        ];
    }
}

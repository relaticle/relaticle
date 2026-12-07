<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Opportunity;

use App\Actions\Opportunity\UpdateOpportunity;
use App\Concerns\OperatesOnCrmEntity;
use App\Enums\CrmEntity;
use App\Http\Resources\V1\OpportunityResource;
use App\Mcp\Tools\BaseUpdateTool;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;

#[Title('Update Opportunity')]
#[Description('Change fields on one opportunity (deal), such as moving it to another stage. Only the fields you pass change, and a custom attribute set to null is cleared. Field codes and option labels differ per workspace, so call get-crm-schema-tool for opportunities before setting a custom attribute (custom field).')]
final class UpdateOpportunityTool extends BaseUpdateTool
{
    use OperatesOnCrmEntity;

    protected function entity(): CrmEntity
    {
        return CrmEntity::Opportunity;
    }

    protected function actionClass(): string
    {
        return UpdateOpportunity::class;
    }

    protected function resourceClass(): string
    {
        return OpportunityResource::class;
    }

    protected function entitySchema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('The opportunity name.'),
            'company_id' => $schema->string()->description('The associated company ID.'),
            'contact_id' => $schema->string()->description('The associated contact (person) ID.'),
        ];
    }

    protected function entityRules(User $user): array
    {
        $workspaceId = $user->currentWorkspace->getKey();

        return [
            'name' => ['sometimes', 'string', 'max:255'],
            'company_id' => ['sometimes', 'nullable', 'string', Rule::exists('companies', 'id')->where('workspace_id', $workspaceId)],
            'contact_id' => ['sometimes', 'nullable', 'string', Rule::exists('people', 'id')->where('workspace_id', $workspaceId)],
        ];
    }
}

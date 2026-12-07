<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Task;

use App\Actions\Task\UpdateTask;
use App\Concerns\OperatesOnCrmEntity;
use App\Enums\CrmEntity;
use App\Http\Resources\V1\TaskResource;
use App\Mcp\Tools\BaseUpdateTool;
use App\Models\User;
use App\Models\Workspace;
use App\Rules\ArrayExistsForWorkspace;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;

#[Title('Update Task')]
#[Description('Change fields on one task, such as marking it done or moving its due date. Only the fields you pass change, and a custom attribute set to null is cleared. Field codes and option labels differ per workspace, so call get-crm-schema-tool for tasks before setting a custom attribute (custom field).')]
final class UpdateTaskTool extends BaseUpdateTool
{
    use OperatesOnCrmEntity;

    protected function openWorldHint(): bool
    {
        return true;
    }

    protected function entity(): CrmEntity
    {
        return CrmEntity::Task;
    }

    protected function actionClass(): string
    {
        return UpdateTask::class;
    }

    protected function resourceClass(): string
    {
        return TaskResource::class;
    }

    protected function entitySchema(JsonSchema $schema): array
    {
        return [
            'title' => $schema->string()->description('The task title.'),
            'company_ids' => $schema->array()->items($schema->string())->description('Company IDs to link. Omit to leave unchanged, pass [] to remove all.'),
            'people_ids' => $schema->array()->items($schema->string())->description('People IDs to link. Omit to leave unchanged, pass [] to remove all.'),
            'opportunity_ids' => $schema->array()->items($schema->string())->description('Opportunity IDs to link. Omit to leave unchanged, pass [] to remove all.'),
            'assignee_ids' => $schema->array()->items($schema->string())->description('User IDs to assign this task to. Use whoami tool to discover valid user IDs.'),
        ];
    }

    protected function entityRules(User $user): array
    {
        /** @var Workspace $workspace */
        $workspace = $user->currentWorkspace;
        $workspaceId = $workspace->getKey();
        $workspaceMemberIds = $workspace->allUsers()->pluck('id')->all();

        return [
            'title' => ['sometimes', 'string', 'max:255'],
            'company_ids' => ['sometimes', 'array'],
            'company_ids.*' => ['string', new ArrayExistsForWorkspace('companies', 'company_ids', $workspaceId)],
            'people_ids' => ['sometimes', 'array'],
            'people_ids.*' => ['string', new ArrayExistsForWorkspace('people', 'people_ids', $workspaceId)],
            'opportunity_ids' => ['sometimes', 'array'],
            'opportunity_ids.*' => ['string', new ArrayExistsForWorkspace('opportunities', 'opportunity_ids', $workspaceId)],
            'assignee_ids' => ['sometimes', 'array'],
            'assignee_ids.*' => ['string', Rule::in($workspaceMemberIds)],
        ];
    }
}

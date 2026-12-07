<?php

declare(strict_types=1);

namespace App\Actions\Task;

use App\Enums\CustomFields\TaskField;
use App\Models\CustomField;
use App\Models\CustomFieldOption;
use App\Models\Task;
use App\Models\User;
use Relaticle\CustomAttributes\Enums\OptionCategory;
use Relaticle\CustomAttributes\Services\TenantContextService;

final readonly class CompleteTask
{
    public function execute(User $user, Task $task): void
    {
        abort_unless($user->can('update', $task), 403);

        // The custom-fields tenant scope and saveCustomFieldValue() both resolve
        // against the ambient tenant context, so pin it to the task's own workspace:
        // a caller holding a task from another of the user's workspaces must not get
        // a foreign status field id written onto it.
        $previousTenantId = TenantContextService::getCurrentTenantId();
        TenantContextService::setTenantId($task->workspace_id);

        try {
            /** @var CustomField|null $status */
            $status = CustomField::query()
                ->with('options')
                ->forEntity(Task::class)
                ->where('code', TaskField::STATUS)
                ->first();

            $completed = $status?->optionsInCategory(OptionCategory::Completed)->first();

            abort_unless(
                $status instanceof CustomField && $completed instanceof CustomFieldOption,
                422,
                __('This workspace has no completed task status.'),
            );

            $task->saveCustomFieldValue($status, $completed->getKey());
        } finally {
            TenantContextService::setTenantId($previousTenantId);
        }
    }
}

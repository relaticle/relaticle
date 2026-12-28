<?php

declare(strict_types=1);

namespace App\Actions\Task;

use App\Enums\CustomAttributes\TaskField;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use App\Models\Task;
use App\Models\User;
use Relaticle\CustomAttributes\Enums\OptionCategory;
use Relaticle\CustomAttributes\Services\TenantContextService;

final readonly class CompleteTask
{
    /**
     * @return string the status the task had, empty when it had none
     */
    public function execute(User $user, Task $task): string
    {
        abort_unless($user->can('update', $task), 403);

        // The custom-attributes tenant scope and saveCustomAttributeValue() both resolve
        // against the ambient tenant context, so pin it to the task's own workspace:
        // a caller holding a task from another of the user's workspaces must not get
        // a foreign status field id written onto it.
        $previousTenantId = TenantContextService::explicitTenantId();
        TenantContextService::setTenantId($task->workspace_id);

        try {
            /** @var CustomAttribute|null $status */
            $status = CustomAttribute::query()
                ->with('options')
                ->forEntity(Task::class)
                ->where('code', TaskField::STATUS)
                ->first();

            $completed = $status?->optionsInCategory(OptionCategory::Completed)->first();

            abort_unless(
                $status instanceof CustomAttribute && $completed instanceof CustomAttributeOption,
                422,
                __('This workspace has no completed task status.'),
            );

            $previous = (string) $task->loadMissing('customAttributeValues.customAttribute.options')->getCustomAttributeValue($status);
            $task->saveCustomAttributeValue($status, $completed->getKey());

            return $previous;
        } finally {
            TenantContextService::setTenantId($previousTenantId);
        }
    }
}

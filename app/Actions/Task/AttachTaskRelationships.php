<?php

declare(strict_types=1);

namespace App\Actions\Task;

use App\Models\Task;
use App\Models\User;
use App\Support\CrmRelationshipSync;
use App\Support\TenantFkValidator;

final readonly class AttachTaskRelationships
{
    public function __construct(
        private NotifyTaskAssignees $notifyAssignees,
        private ChangeTask $change,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(User $user, Task $task, array $data): Task
    {
        abort_unless($user->can('update', $task), 403);
        abort_unless($task->workspace_id === $user->current_workspace_id, 403);

        TenantFkValidator::assertOwnedMany($user, $data, CrmRelationshipSync::OWNED_MODELS);
        TenantFkValidator::assertUsersInWorkspace($user, $data, ['assignee_ids']);

        /** @var array<int, string> $newAssigneeIds */
        $newAssigneeIds = [];

        $this->change->execute($user, $task, function (Task $lockedTask) use ($data, &$newAssigneeIds): void {
            $attached = CrmRelationshipSync::attach($lockedTask, $data);
            $newAssigneeIds = $attached['assignee_ids'] ?? [];
        });

        $task->refresh();
        $this->notifyAssignees->execute($task, $newAssigneeIds, $user);

        return $task;
    }
}

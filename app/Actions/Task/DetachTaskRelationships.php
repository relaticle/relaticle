<?php

declare(strict_types=1);

namespace App\Actions\Task;

use App\Models\Task;
use App\Models\User;
use App\Support\CrmRelationshipSync;
use App\Support\TenantFkValidator;

final readonly class DetachTaskRelationships
{
    public function __construct(private ChangeTask $change) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(User $user, Task $task, array $data): Task
    {
        abort_unless($user->can('update', $task), 403);
        abort_unless($task->workspace_id === $user->current_workspace_id, 403);

        TenantFkValidator::assertOwnedMany($user, $data, CrmRelationshipSync::OWNED_MODELS);

        $this->change->execute($user, $task, static function (Task $locked) use ($data): void {
            CrmRelationshipSync::detach($locked, $data);
        });

        return $task->refresh();
    }
}

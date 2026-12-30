<?php

declare(strict_types=1);

namespace App\Domain\Tasks\Actions;

use App\Actions\Task\UpdateTask;
use App\Enums\CrmEntity;
use App\Enums\CustomAttributes\TaskField;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use App\Models\Task;
use App\Models\User;
use App\Support\CustomAttributes\WorkspaceCustomAttributes;

final readonly class ReopenTask
{
    public function __construct(
        private WorkspaceCustomAttributes $attributes,
        private UpdateTask $update,
    ) {}

    /**
     * Without a status the task goes to the first open one. An empty status is what a task had before it was given any.
     */
    public function execute(User $user, Task $task, ?string $statusId = null): void
    {
        $status = $this->attributes->forEntity($task->workspace_id, CrmEntity::Task->value)->firstWhere('code', TaskField::STATUS->value);

        if (! $status instanceof CustomAttribute) {
            return;
        }

        $finished = $status->terminalOptionIds();
        $option = $status->options->first(static fn (CustomAttributeOption $option): bool => $statusId === null
            ? ! in_array((string) $option->getKey(), $finished, true)
            : (string) $option->getKey() === $statusId);

        if ($option instanceof CustomAttributeOption || $statusId === '') {
            $this->update->execute($user, $task, ['custom_attributes' => [$status->code => $option?->getKey()]]);
        }
    }
}

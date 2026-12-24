<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Enums\CrmEntity;
use App\Enums\CustomAttributes\TaskField;
use App\Models\CustomAttribute;
use App\Models\Task;
use App\Models\Workspace;
use App\Support\CustomAttributes\WorkspaceCustomAttributes;
use Carbon\CarbonInterface;
use Filament\Facades\Filament;
use Livewire\Attributes\Computed;

/**
 * A table of tasks whose phone rows carry a tick that completes the task.
 *
 * @property-read list<string> $finishedStatusIds
 */
trait TicksTasks
{
    use CompletesTasks;

    protected function tickableTask(string $taskId): ?Task
    {
        return Task::query()->find($taskId);
    }

    protected function tasksTicked(): void
    {
        $this->dispatch('related-records-changed');
    }

    /**
     * @return list<string>
     */
    #[Computed]
    public function finishedStatusIds(): array
    {
        return $this->taskField(TaskField::STATUS)?->terminalOptionIds() ?? [];
    }

    protected function isFinished(Task $task): bool
    {
        $status = $this->taskField(TaskField::STATUS);

        return $status instanceof CustomAttribute
            && in_array((string) $task->getCustomAttributeValue($status), $this->finishedStatusIds, true);
    }

    protected function isOverdue(Task $task): bool
    {
        $due = $this->taskField(TaskField::DUE_DATE);
        $date = $due instanceof CustomAttribute ? $task->getCustomAttributeValue($due) : null;

        return $date instanceof CarbonInterface && $date->isPast() && ! $this->isFinished($task);
    }

    private function taskField(TaskField $field): ?CustomAttribute
    {
        /** @var Workspace $workspace */
        $workspace = Filament::getTenant();

        return resolve(WorkspaceCustomAttributes::class)
            ->forEntity($workspace, CrmEntity::Task->value)
            ->firstWhere('code', $field->value);
    }
}

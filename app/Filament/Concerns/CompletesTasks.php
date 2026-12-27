<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Actions\Task\CompleteTask;
use App\Actions\Task\UpdateTask;
use App\Enums\CrmEntity;
use App\Enums\CustomAttributes\TaskField;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use App\Models\Task;
use App\Models\User;
use App\Support\CustomAttributes\WorkspaceCustomAttributes;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Livewire\Attributes\On;

/**
 * A page whose tasks can be ticked off, and put back with Undo.
 */
trait CompletesTasks
{
    abstract protected function tickableTask(string $taskId): ?Task;

    abstract protected function tasksTicked(): void;

    public function completeTask(string $taskId): void
    {
        $task = $this->tickableTask($taskId);

        if ($task instanceof Task) {
            $status = $this->taskStatusField($task);
            $previous = $status instanceof CustomAttribute ? (string) $task->loadMissing('customAttributeValues.customAttribute.options')->getCustomAttributeValue($status) : '';

            resolve(CompleteTask::class)->execute($this->tickingUser(), $task);

            Notification::make()
                ->success()
                ->title(__('filament/pages/dashboard.tasks.completed'))
                ->actions([
                    Action::make('undo')
                        ->label(__('filament/pages/boards.view_settings.undo'))
                        ->dispatch('reopen-task', ['taskId' => $taskId, 'statusId' => $previous])
                        ->close(),
                ])
                ->send();
        }

        $this->tasksTicked();
    }

    /**
     * Without a status the task goes to the first open one. An empty status is what a task had before it was given any.
     */
    #[On('reopen-task')]
    public function reopenTask(string $taskId, ?string $statusId = null): void
    {
        $task = $this->tickableTask($taskId);
        $status = $task instanceof Task ? $this->taskStatusField($task) : null;

        if (! $task instanceof Task || ! $status instanceof CustomAttribute) {
            return;
        }

        $finished = $status->terminalOptionIds();
        $option = $status->options->first(fn (CustomAttributeOption $option): bool => $statusId === null
            ? ! in_array((string) $option->getKey(), $finished, true)
            : (string) $option->getKey() === $statusId);

        if ($option instanceof CustomAttributeOption || $statusId === '') {
            resolve(UpdateTask::class)->execute($this->tickingUser(), $task, [
                'custom_attributes' => [$status->code => $option?->getKey()],
            ]);
        }

        $this->tasksTicked();
    }

    private function taskStatusField(Task $task): ?CustomAttribute
    {
        return resolve(WorkspaceCustomAttributes::class)
            ->forEntity($task->workspace_id, CrmEntity::Task->value)
            ->firstWhere('code', TaskField::STATUS->value);
    }

    private function tickingUser(): User
    {
        /** @var User */
        return Filament::auth()->user();
    }
}

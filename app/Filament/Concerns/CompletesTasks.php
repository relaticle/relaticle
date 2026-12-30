<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Actions\Task\CompleteTask;
use App\Domain\Tasks\Actions\ReopenTask;
use App\Models\Task;
use App\Models\User;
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
            $previous = resolve(CompleteTask::class)->execute($this->tickingUser(), $task);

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

    #[On('reopen-task')]
    public function reopenTask(string $taskId, ?string $statusId = null): void
    {
        $task = $this->tickableTask($taskId);

        if ($task instanceof Task) {
            resolve(ReopenTask::class)->execute($this->tickingUser(), $task, $statusId);
            $this->tasksTicked();
        }
    }

    private function tickingUser(): User
    {
        /** @var User */
        return Filament::auth()->user();
    }
}

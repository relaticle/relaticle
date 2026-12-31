<?php

declare(strict_types=1);

namespace App\Filament\Resources\TaskResource\Pages;

use App\Filament\Concerns\HasCustomAttributeColumns;
use App\Filament\Concerns\HasViewSwitcher;
use App\Filament\Concerns\KeepsOpenTaskInUrl;
use App\Filament\Concerns\TicksTasks;
use App\Filament\Resources\TaskResource;
use App\Models\Task;
use App\Web\Records\Controllers\RecordPageController;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\On;
use Override;
use Relaticle\CustomAttributes\Contracts\TracksPendingValues;

final class ManageTasks extends ManageRecords implements TracksPendingValues
{
    use HasCustomAttributeColumns;
    use HasViewSwitcher;
    use KeepsOpenTaskInUrl;
    use TicksTasks;

    protected static string $resource = TaskResource::class;

    protected static string|array $routeMiddleware = 'react.pages:'.RecordPageController::class.',index,tasks';

    #[Override]
    public function mount(): void
    {
        parent::mount();

        if ($this->defaultTableAction !== EditAction::getDefaultName()) {
            return;
        }

        if (! is_string($this->defaultTableActionRecord)) {
            return;
        }

        $task = Task::query()->find($this->defaultTableActionRecord);

        // A link to edit a task (a notification, the home page) still opens it for a member who may only view it.
        if ($task instanceof Task && Gate::denies('update', $task)) {
            $this->defaultTableAction = ViewAction::getDefaultName();
        }
    }

    #[Override]
    protected function getHeaderActions(): array
    {
        return TaskResource::collectionActions();
    }

    #[On('ai-write-completed')]
    public function refreshOnAiWrite(): void
    {
        // Filament table auto-refreshes on Livewire re-render
    }
}

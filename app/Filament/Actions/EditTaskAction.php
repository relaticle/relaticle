<?php

declare(strict_types=1);

namespace App\Filament\Actions;

use App\Actions\Task\UpdateTask;
use App\Models\Task;
use App\Models\User;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Relaticle\Sequences\Queries\RunProgressQuery;

final class EditTaskAction extends EditAction
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->modalContent(static function (self $action, ?Task $record, RunProgressQuery $progress): ?View {
            $user = Filament::auth()->user();
            $ids = $record instanceof Task && $user instanceof User ? $progress->forRecord($user, $record) : [];

            return $ids !== [] ? view('sequences::components.record-runs', [
                'ids' => $ids, 'taskId' => $record->id, 'actionIndex' => $action->getNestingIndex(),
            ]) : null;
        });

        $this->using(function (Task $record, array $data): Task {
            /** @var User $user */
            $user = Filament::auth()->user();
            // The picker lists members only, so a former member never comes back in its state.
            $former = $record->assignees()->whereNotIn('users.id', User::query()->memberOf($record->workspace)->select('users.id'))->pluck('users.id')->all();

            try {
                return resolve(UpdateTask::class)->execute($user, $record, [
                    ...$data, ...$data['relations'], 'assignee_ids' => [...$data['assignees'] ?? [], ...$former],
                ]);
            } catch (ValidationException $exception) {
                $messages = [];
                foreach ($exception->errors() as $key => $errors) {
                    $field = match ($key) {
                        'date' => 'custom_attributes.due_date',
                        'assignee', 'assignees', 'assignee_ids' => 'assignees',
                        'hold', 'stale' => 'title',
                        default => null,
                    };
                    $messages[$field === null ? $key : "mountedActions.{$this->getNestingIndex()}.data.$field"] = $errors;
                }

                throw ValidationException::withMessages($messages);
            }
        });
    }
}

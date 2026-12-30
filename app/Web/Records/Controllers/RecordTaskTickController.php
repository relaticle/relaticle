<?php

declare(strict_types=1);

namespace App\Web\Records\Controllers;

use App\Actions\Task\CompleteTask;
use App\Attributes\ActiveWorkspace;
use App\Domain\Records\Queries\RecordsQuery;
use App\Domain\Tasks\Actions\ReopenTask;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Records\Enums\RecordPage;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class RecordTaskTickController
{
    public function __construct(private RecordsQuery $query) {}

    public function store(#[RouteParameter('records')] RecordPage $records, #[RouteParameter('record')] ?string $record, #[RouteParameter('task')] string $task, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, CompleteTask $complete): JsonResponse
    {
        return response()->json(['previous' => $complete->execute($user, $this->task($workspace, $records, $record, $task))]);
    }

    /**
     * Without `status` the task goes to the first open one. Undo sends the status the task had.
     */
    public function destroy(#[RouteParameter('records')] RecordPage $records, Request $request, #[RouteParameter('record')] ?string $record, #[RouteParameter('task')] string $task, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, ReopenTask $reopen): JsonResponse
    {
        $request->validate(['status' => ['nullable', 'string']]);
        $reopen->execute($user, $this->task($workspace, $records, $record, $task), $request->exists('status') ? (string) $request->input('status') : null);

        return response()->json([]);
    }

    /**
     * @param  ?string  $record  the record whose page lists the task, or null in the list of all tasks
     */
    private function task(Workspace $workspace, RecordPage $records, ?string $record, string $id): Task
    {
        return $record === null
            ? Task::query()->whereBelongsTo($workspace)->findOrFail($id)
            : $this->query->find($workspace, $records->entity(), $record)->tasks()->findOrFail($id);
    }
}

<?php

declare(strict_types=1);

namespace App\Web\Records\Controllers;

use App\Actions\Task\CompleteTask;
use App\Domain\Records\Support\RecordTable;
use App\Domain\Tasks\Actions\ReopenTask;
use App\Models\Task;
use App\Models\User;
use App\Web\Records\Enums\RecordPage;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class RecordTaskTickController
{
    public function __construct(private RecordTable $table) {}

    public function store(#[RouteParameter('records')] RecordPage $records, #[RouteParameter('record')] string $record, #[RouteParameter('task')] string $task, #[CurrentUser] User $user, CompleteTask $complete): JsonResponse
    {
        return response()->json(['previous' => $complete->execute($user, $this->task($records, $record, $task))]);
    }

    /**
     * Without `status` the task goes to the first open one. Undo sends the status the task had.
     */
    public function destroy(#[RouteParameter('records')] RecordPage $records, Request $request, #[RouteParameter('record')] string $record, #[RouteParameter('task')] string $task, #[CurrentUser] User $user, ReopenTask $reopen): JsonResponse
    {
        $request->validate(['status' => ['nullable', 'string']]);
        $reopen->execute($user, $this->task($records, $record, $task), $request->exists('status') ? (string) $request->input('status') : null);

        return response()->json([]);
    }

    private function task(RecordPage $records, string $record, string $id): Task
    {
        /** @var Task */
        return $this->table->record($records, $record)->tasks()->findOrFail($id);
    }
}

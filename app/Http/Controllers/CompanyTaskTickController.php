<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Task\CompleteTask;
use App\Actions\Task\ReopenTask;
use App\Models\Company;
use App\Models\Task;
use App\Models\User;
use App\Services\Companies\CompaniesTable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class CompanyTaskTickController
{
    public function __construct(private CompaniesTable $table) {}

    public function store(#[RouteParameter('company')] string $company, #[RouteParameter('task')] string $task, #[CurrentUser] User $user, CompleteTask $complete): JsonResponse
    {
        return response()->json(['previous' => $complete->execute($user, $this->task($company, $task))]);
    }

    /**
     * Without `status` the task goes to the first open one. Undo sends the status the task had.
     */
    public function destroy(Request $request, #[RouteParameter('company')] string $company, #[RouteParameter('task')] string $task, #[CurrentUser] User $user, ReopenTask $reopen): JsonResponse
    {
        $request->validate(['status' => ['nullable', 'string']]);
        $reopen->execute($user, $this->task($company, $task), $request->exists('status') ? (string) $request->input('status') : null);

        return response()->json([]);
    }

    private function task(string $company, string $id): Task
    {
        /** @var Task */
        return Company::withTrashed()->whereBelongsTo($this->table->workspace())->findOrFail($company)->tasks()->findOrFail($id);
    }
}

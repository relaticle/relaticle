<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Jobs;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Relaticle\Sequences\Actions\ActAsSystem;
use Relaticle\Sequences\Actions\StopRun;
use Relaticle\Sequences\Models\Enrollment;

#[Tries(3)]
#[Timeout(280)]
final class StopRunsJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $workspaceId,
        public readonly string $sequenceId,
        public readonly string $userId,
        public readonly string $reason,
        public readonly string $requestId,
    ) {
        $this->onQueue('imports');
    }

    public function handle(ActAsSystem $system, StopRun $stop): void
    {
        $workspace = Workspace::query()->find($this->workspaceId);
        $user = $workspace ? User::query()->memberOf($workspace)->find($this->userId) : null;
        if (! $workspace || ! $user) {
            return;
        }
        $user->forceFill(['current_workspace_id' => $workspace->id])->setRelation('currentWorkspace', $workspace);

        $system->execute($workspace, function () use ($user, $stop): void {
            Auth::guard('web')->setUser($user);
            Enrollment::query()->where('sequence_id', $this->sequenceId)->whereNull('ended_at')->eachById(function (Enrollment $row) use ($user, $stop): void {
                try {
                    $stop->execute($user, $row, $this->reason, $this->requestId);
                } catch (ModelNotFoundException|ValidationException) {
                    // It ended, or its record was deleted, between the read and the stop.
                }
            });
        });
    }
}

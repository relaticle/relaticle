<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Actions\Task\UpdateTask;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Relaticle\Sequences\Models\Enrollment;

final readonly class ReassignStep
{
    public function __construct(private ChangeEnrollment $change, private UpdateTask $update) {}

    public function execute(User $user, Enrollment $enrollment, string $stepId, string $assignee, string $requestId, ?int $revision = null): void
    {
        $this->change->execute($user, $enrollment, $stepId, $requestId, 'reassigned', function (Enrollment $row, User $actor) use ($assignee, $stepId): void {
            if (! in_array($row->run->state, ['waiting', 'open', 'paused'], true)) {
                throw ValidationException::withMessages(['stale' => __('sequences::work.stale')]);
            }
            if ($row->remaining($row->definition())[0]->isUnattended()) {
                throw ValidationException::withMessages(['assignee' => __('sequences::authority.reassign')]);
            }
            if (! User::query()->memberOf($actor->currentWorkspace)->whereKey($assignee)->exists()) {
                throw ValidationException::withMessages(['assignee' => __('sequences::work.member')]);
            }

            $link = $row->reminders()->whereNull('closed_at')->where('step_id', $stepId)->lockForUpdate()->first();
            if ($link?->task_id !== null) {
                $task = $link->task()->lockForUpdate()->first();
                if (! $task) {
                    throw ValidationException::withMessages(['hold' => __('sequences::work.repair')]);
                }
                if ($task->assignees()->pluck('users.id')->all() !== [$assignee]) {
                    $this->update->execute($actor, $task, ['assignee_ids' => [$assignee]]);
                }
            }
            $row->update(['assignments' => [...($row->assignments ?? []), $stepId => $assignee]]);
        }, $revision, $assignee);
    }
}

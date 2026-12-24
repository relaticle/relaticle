<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Contracts\Entitlements;
use App\Enums\CustomAttributes\TaskField;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Relaticle\CustomAttributes\Enums\OptionCategory;
use Relaticle\Sequences\Data\Step;
use Relaticle\Sequences\Data\StepOutcome;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\SequenceTask;
use Relaticle\Sequences\Timing\StepSchedule;

final readonly class ReconcileTask
{
    public function __construct(
        private ChangeEnrollment $change,
        private PauseRun $pause,
        private ResolveStep $resolve,
        private ReassignStep $reassign,
        private StepSchedule $schedule,
        private Entitlements $entitlements,
    ) {}

    public function execute(User $user, Task $task): void
    {
        $link = SequenceTask::query()->where('workspace_id', $task->workspace_id)->where('task_id', $task->getKey())->first();
        if (! $link) {
            return;
        }
        abort_unless($user->currentWorkspace->id === $task->workspace_id && $user->can($task->trashed() ? 'delete' : 'update', $task), 403);
        $task->load('customAttributeValues.customAttribute');
        $status = SequenceTask::status($task);
        if ($link->closed_at) {
            if ($link->cancellation_pending && ($task->trashed() || $status?->isTerminal())) {
                $link->update(['cancellation_pending' => false]);
            }

            return;
        }

        $row = Enrollment::query()->with('run')->where('run_id', $link->run_id)->sole();
        $run = $row->run;
        if ($row->ended_at || $run->step_id !== $link->step_id || ! in_array($run->state, ['open', 'paused'], true)) {
            return;
        }
        if (! $this->entitlements->allowsSequences($user->currentWorkspace)) {
            if ($run->state === 'open') {
                $row->pauseBySystem('held');
            }

            return;
        }
        $live = Enrollment::query()->whereKey($row->id)->withLiveTarget()->exists();
        $step = $row->remaining($row->definition())[0];
        if (! $task->trashed()) {
            $this->syncPlan($user, $task, $row, $step, $live);
        }
        if ($run->state !== 'open') {
            return;
        }
        if (! $live) {
            $row->pauseBySystem('held');
        } elseif ($task->trashed() || $status === OptionCategory::Cancelled || ! $row->followsTarget($task)) {
            $this->pause->execute($user, $row, $link->step_id, __('sequences::work.repair'), (string) Str::ulid());
        } else {
            $this->completion($user, $row, $link, $status === OptionCategory::Completed, $step->kind);
        }
    }

    private function syncPlan(User $user, Task $task, Enrollment $row, Step $step, bool $live): void
    {
        $assignees = $task->assignees()->pluck('users.id');
        $assignee = $row->assignee($step);
        if ($assignees->count() !== 1 || (! $live && $assignees->sole() !== $assignee)) {
            throw ValidationException::withMessages(['assignees' => __('sequences::work.member')]);
        }

        $due = $task->customAttributeValues->firstWhere('customAttribute.code', TaskField::DUE_DATE->value)?->datetime_value;
        $planned = $row->run->steps()->where('step_id', $step->id)->sole()->planned_at;
        if (! $due instanceof CarbonImmutable || (! $live && ! $planned->equalTo($due))) {
            throw ValidationException::withMessages(['date' => __('sequences::work.future')]);
        }
        if ($assignee !== $assignees->sole()) {
            $this->reassign->execute($user, $row, $step->id, $assignees->sole(), (string) Str::ulid());
        }
        if (! $planned->equalTo($due)) {
            $this->reschedule($user, $row, $due);
        }
    }

    private function reschedule(User $user, Enrollment $row, CarbonImmutable $due): void
    {
        $this->change->execute($user, $row, $row->run->step_id, (string) Str::ulid(), 'rescheduled', function (Enrollment $current) use ($due): void {
            $definition = $current->definition();
            $steps = $current->remaining($definition);
            $run = $current->run;
            $run->reschedule($this->schedule->rescheduled($due, $steps, $definition));
            if ($run->state === 'open' && $run->expected_event === "resolve:$run->step_id") {
                $run->transition('open', $current->expiryAt($steps[0], $steps[1] ?? null), $run->expected_event);
            }
        }, detail: $due->toDateTimeString());
    }

    private function completion(User $user, Enrollment $row, SequenceTask $link, bool $done, string $kind): void
    {
        $id = $link->step_id;
        if ($kind === 'task') {
            if ($done) {
                $this->resolve->execute($user, $row, $id, new StepOutcome('completed', now(), taskId: $link->task_id), (string) Str::ulid());
            }

            return;
        }
        if (($row->run->expected_event === "outcome:$id") === $done) {
            return;
        }

        $this->change->execute($user, $row, $id, (string) Str::ulid(), $done ? 'outcome_needed' : 'reopened', static function (Enrollment $current) use ($id, $done): void {
            $steps = $current->remaining($current->definition());
            $current->run->transition('open', $done ? null : $current->expiryAt($steps[0], $steps[1] ?? null), $done ? "outcome:$id" : "resolve:$id");
        });
    }
}

<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Actions\Task\UpdateTask;
use App\Enums\CreationSource;
use App\Enums\CustomAttributes\TaskField;
use App\Models\Task;
use App\Models\User;
use App\Support\CurrentSource;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Relaticle\CustomAttributes\Enums\OptionCategory;
use Relaticle\EmailIntegration\Data\AgentConnection;
use Relaticle\EmailIntegration\EmailIntegrationServiceProvider;
use Relaticle\Sequences\Data\Definition;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\SequenceTask;
use Relaticle\Sequences\Queries\AuthorityQuery;
use Relaticle\Sequences\Timing\StepSchedule;

final readonly class ResumeRun
{
    public function __construct(
        private ChangeEnrollment $change,
        private UpdateTask $update,
        private StepSchedule $schedule,
        private ReconcileTask $reconcile,
        private AuthorityQuery $authority,
    ) {}

    public function execute(User $user, Enrollment $enrollment, string $stepId, ?CarbonImmutable $date, string $requestId, ?int $revision = null, ?AgentConnection $connection = null): void
    {
        $date = $date?->utc();
        DB::transaction(function () use ($user, $enrollment, $stepId, $date, $requestId, $revision, $connection): void {
            $restored = false;
            $this->change->execute($user, $enrollment, $stepId, $requestId, 'resumed', function (Enrollment $row, User $actor) use ($date, $stepId, $connection, &$restored): void {
                if ($row->run->state !== 'paused') {
                    throw ValidationException::withMessages(['stale' => __('sequences::work.stale')]);
                }
                $definition = $row->definition();
                $this->bind($row, $actor, $connection, $definition);
                if ($row->pendingSignal() !== null) {
                    $this->restore($row, $stepId, $definition);
                    $restored = true;

                    return;
                }
                if (! $date instanceof CarbonImmutable) {
                    throw ValidationException::withMessages(['date' => __('sequences::work.invalid')]);
                }
                $this->reopen($row, $actor, $stepId, $date, $definition);
            }, $revision, $date?->toDateTimeString());
            if ($restored) {
                $this->catchUp($user, $enrollment, $stepId);
            }
        });
    }

    private function bind(Enrollment $row, User $actor, ?AgentConnection $connection, Definition $definition): void
    {
        if ($connection?->isCredential() !== true) {
            if (CurrentSource::get() === CreationSource::WEB && $row->owner_id === $actor->id) {
                $row->releaseFromConnection($actor->id, CreationSource::WEB->value);
            }

            return;
        }
        if (! $definition->sendsMail()) {
            return;
        }
        if ($row->owner_id !== $actor->id) {
            throw ValidationException::withMessages(['connection' => __('sequences::authority.start_owner')]);
        }
        if (! EmailIntegrationServiceProvider::enabled()) {
            throw ValidationException::withMessages(['connection' => __('sequences::authority.integration')]);
        }
        if ($this->authority->callerRefusal($row->workspace_id, $actor, $connection) !== null) {
            throw ValidationException::withMessages(['connection' => __('sequences::authority.start_grant')]);
        }
        $row->update(['credential_user_id' => $actor->id, ...$connection->credential()]);
    }

    private function restore(Enrollment $row, string $stepId, Definition $definition): void
    {
        $run = $row->run;
        $run->restore();
        if ($run->state !== 'open' || $run->expected_event !== "resolve:$stepId") {
            return;
        }
        $steps = $row->remaining($definition);
        $run->transition('open', $row->expiryAt($steps[0], $steps[1] ?? null), $run->expected_event);
    }

    private function catchUp(User $user, Enrollment $enrollment, string $stepId): void
    {
        $link = $enrollment->reminders()->whereNull('closed_at')->where('step_id', $stepId)->first();
        $task = $link?->task()->withTrashed()->first();
        if ($task instanceof Task) {
            $this->reconcile->execute($user, $task);
        }
    }

    private function reopen(Enrollment $row, User $actor, string $stepId, CarbonImmutable $date, Definition $definition): void
    {
        $steps = $row->remaining($definition);
        $row->run->reschedule($this->schedule->rescheduled($date, $steps, $definition));
        $link = $row->reminders()->whereNull('closed_at')->where('step_id', $stepId)->lockForUpdate()->first();
        if (! $link || $link->task_id === null) {
            $link?->delete();
            $row->run->transition('waiting', $date);

            return;
        }

        $task = $link->task()->with('customAttributeValues.customAttribute')->lockForUpdate()->first();
        if (! $task || ! $row->followsTarget($task) || in_array(SequenceTask::status($task), [OptionCategory::Completed, OptionCategory::Cancelled], true)) {
            throw ValidationException::withMessages(['hold' => __('sequences::work.repair')]);
        }
        $task = $this->update->execute($actor, $task, [
            'custom_attributes' => [TaskField::DUE_DATE->value => $date->toDateTimeString()],
        ]);
        $stored = $task->customAttributeValues->firstWhere('customAttribute.code', TaskField::DUE_DATE->value);
        if (! $stored?->datetime_value?->equalTo($date)) {
            throw ValidationException::withMessages(['hold' => __('sequences::work.hold')]);
        }
        $row->run->transition('open', $row->expiryAt($steps[0], $steps[1] ?? null), "resolve:$stepId");
    }
}

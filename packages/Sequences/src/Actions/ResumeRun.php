<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Actions\Task\UpdateTask;
use App\Enums\CustomAttributes\TaskField;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Relaticle\CustomAttributes\Enums\OptionCategory;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\SequenceTask;
use Relaticle\Sequences\Timing\StepSchedule;

final readonly class ResumeRun
{
    public function __construct(private ChangeEnrollment $change, private UpdateTask $update, private StepSchedule $schedule) {}

    public function execute(User $user, Enrollment $enrollment, string $stepId, CarbonImmutable $date, string $requestId, ?int $revision = null): void
    {
        $date = $date->utc();
        $this->change->execute($user, $enrollment, $stepId, $requestId, 'resumed', function (Enrollment $row, User $actor) use ($date, $stepId): void {
            if ($row->run->state !== 'paused') {
                throw ValidationException::withMessages(['stale' => __('sequences::work.stale')]);
            }
            $definition = $row->definition();
            $steps = $row->remaining($definition);
            $row->run->reschedule($this->schedule->rescheduled($date, $steps, $definition));
            $link = $row->reminders()->whereNull('closed_at')->where('step_id', $stepId)->lockForUpdate()->first();
            if (! $link) {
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
        }, $revision, $date->toDateTimeString());
    }
}

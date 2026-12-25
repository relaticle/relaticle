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

final readonly class ReopenStep
{
    public function __construct(private UpdateTask $update, private StepSchedule $schedule) {}

    // Plans the current step again for the date and every later step after it. The caller holds the run row.
    public function execute(Enrollment $row, User $actor, CarbonImmutable $date): void
    {
        $definition = $row->definition();
        $steps = $row->remaining($definition);
        $stepId = $steps[0]->id;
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

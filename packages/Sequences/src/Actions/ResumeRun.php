<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Actions\Task\UpdateTask;
use App\Enums\CustomAttributes\TaskField;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Relaticle\Sequences\Models\Enrollment;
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
            if (! $date->isFuture() || ! $this->schedule->window($date, $definition)->equalTo($date)) {
                throw ValidationException::withMessages(['date' => __('sequences::work.future')]);
            }
            $steps = $row->remaining($definition);
            $current = array_shift($steps);
            $forecast = $this->schedule->forecast($date, $steps, $definition);
            $row->run->reschedule([$stepId => $date, ...$forecast]);
            $link = $row->reminders()->whereNull('closed_at')->where('step_id', $stepId)->lockForUpdate()->first();
            if (! $link) {
                $row->run->transition('waiting', $date);

                return;
            }

            $task = $this->update->execute($actor, $link->task()->firstOrFail(), [
                'custom_attributes' => [TaskField::DUE_DATE->value => $date->toDateTimeString()],
            ]);
            $stored = $task->customAttributeValues->firstWhere('customAttribute.code', TaskField::DUE_DATE->value);
            if (! $stored?->datetime_value?->equalTo($date)) {
                throw ValidationException::withMessages(['hold' => __('sequences::work.hold')]);
            }
            $expiry = $current->canExpire() && $forecast ? reset($forecast) : null;
            $row->run->transition('open', $expiry, "resolve:$stepId");
        }, $revision, $date->toDateTimeString());
    }
}

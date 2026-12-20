<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Actions\Task\CompleteTask;
use App\Actions\Task\UpdateTask;
use App\Enums\CustomAttributes\TaskField;
use App\Models\CustomAttribute;
use App\Models\Task;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Relaticle\CustomAttributes\Enums\OptionCategory;
use Relaticle\Sequences\Models\Enrollment;

final readonly class CloseReminder
{
    public function __construct(private CompleteTask $complete, private UpdateTask $update) {}

    public function execute(User $actor, Enrollment $row, bool $attempted, ?string $taskId = null): void
    {
        $link = $row->reminders()->whereNull('closed_at')->where('step_id', $row->run->step_id)->lockForUpdate()->first();
        if ($taskId !== null && $link?->task_id !== $taskId) {
            throw ValidationException::withMessages(['stale' => __('sequences::work.stale')]);
        }
        $task = $link?->task()->with('customAttributeValues.customAttribute')->lockForUpdate()->first();
        if (! $task && $attempted) {
            throw ValidationException::withMessages(['hold' => __('sequences::work.hold')]);
        }
        if (! $link) {
            return;
        }

        $link->update(['closed_at' => now()]);
        if (! $task) {
            return;
        }
        $status = CustomAttribute::query()->forEntity(Task::class)->where('code', TaskField::STATUS)->active()->with('options')->first();
        $current = $status ? $task->getCustomAttributeValue($status) : null;
        if ($status && in_array($current, $status->optionIdsIn(OptionCategory::Completed, OptionCategory::Cancelled), true)) {
            return;
        }
        if ($attempted) {
            if (! $status?->optionIdsIn(OptionCategory::Completed)) {
                throw ValidationException::withMessages(['hold' => __('sequences::work.hold')]);
            }
            $this->complete->execute($actor, $task);

            return;
        }

        $cancelled = $status?->optionIdsIn(OptionCategory::Cancelled)[0] ?? null;
        if (! $cancelled) {
            $link->update(['cancellation_pending' => true]);

            return;
        }
        $this->update->execute($actor, $task, ['custom_attributes' => [TaskField::STATUS->value => $cancelled]]);
    }
}

<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Actions\Task\CreateTask;
use App\Enums\CustomAttributes\TaskField;
use App\Models\CustomAttribute;
use App\Models\Task;
use App\Models\User;
use App\Support\Locales;
use Illuminate\Auth\Access\AuthorizationException;
use Relaticle\Sequences\Data\PreparedStep;
use Relaticle\Sequences\Data\Step;
use Relaticle\Sequences\Data\StepFiles;
use Relaticle\Sequences\Exceptions\ReminderBlocked;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\SequenceTask;
use Relaticle\Sequences\Queries\EnrollmentPreviewQuery;
use RuntimeException;

final readonly class OpenReminder
{
    public function __construct(private CreateTask $create, private EnrollmentPreviewQuery $previews) {}

    public function execute(User $owner, Enrollment $enrollment, Step $step, PreparedStep $prepared): void
    {
        $run = $enrollment->run;
        throw_if($owner->id !== $enrollment->owner_id || $owner->cannot('create', Task::class)
            || $run->step_id !== $step->id || ! $this->previews->matchesAudience($owner, $enrollment), AuthorizationException::class);

        throw_if($step->mode !== 'reminder', AuthorizationException::class);
        $assignee = $enrollment->assignee($step);
        $due = $run->steps()->where('step_id', $step->id)->sole()->planned_at;
        $attributes = [TaskField::DUE_DATE->value => $due->toDateTimeString()];
        $description = ($step->notes === '' ? '' : '<p>'.nl2br(e($step->notes)).'</p>')
            .Locales::within($owner->effectiveLocale(), static fn (): string => $prepared->message(StepFiles::ofRun($enrollment->id)));
        if ($description !== '') {
            $attributes[TaskField::DESCRIPTION->value] = $description;
        }

        $codes = array_keys($attributes);
        $types = CustomAttribute::query()->forEntity(Task::class)->active()->whereIn('code', $codes)->sharedLock()->pluck('type', 'code');
        foreach ($codes as $code) {
            throw_unless($types->get($code) === TaskField::from($code)->getFieldType(), ReminderBlocked::class, $code);
        }

        $task = $this->create->execute($owner, [
            'title' => $step->title, 'assignee_ids' => [$assignee],
            $enrollment->target_type.'_ids' => [$enrollment->target_id],
            'custom_attributes' => $attributes,
        ]);
        $stored = $task->customAttributeValues->firstWhere('customAttribute.code', TaskField::DUE_DATE->value);
        throw_unless($stored?->datetime_value?->equalTo($due), RuntimeException::class, 'The task due date could not be saved.');

        SequenceTask::query()->create([
            'workspace_id' => $run->workspace_id, 'run_id' => $run->id, 'step_id' => $step->id, 'task_id' => $task->getKey(),
        ]);
    }
}

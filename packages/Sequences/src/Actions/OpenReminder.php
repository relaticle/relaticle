<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Actions\Task\CreateTask;
use App\Enums\CustomAttributes\TaskField;
use App\Models\CustomAttribute;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Relaticle\Sequences\Exceptions\ReminderBlocked;
use Relaticle\Sequences\Execution\Models\Run;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\SequenceTask;
use Relaticle\Sequences\Models\SequenceVersion;
use Relaticle\Sequences\Queries\EnrollmentPreviewQuery;
use RuntimeException;

final readonly class OpenReminder
{
    public function __construct(private CreateTask $create, private EnrollmentPreviewQuery $previews) {}

    public function execute(User $owner, Enrollment $enrollment, Run $run): ?CarbonImmutable
    {
        throw_if($owner->id !== $enrollment->owner_id || $owner->cannot('create', Task::class)
            || $run->id !== $enrollment->run_id || ! $this->previews->matchesAudience($owner, $enrollment), AuthorizationException::class);

        $version = SequenceVersion::query()->where('sequence_id', $enrollment->sequence_id)->findOrFail($run->version_id);
        $steps = $enrollment->input()->steps($version->definition);
        $index = array_search($run->step_id, array_column($steps, 'id'), true);
        throw_if($index === false || $steps[$index]->mode !== 'reminder', AuthorizationException::class);

        $step = $steps[$index];
        $assignee = $step->assigneeId ?? $owner->id;
        $due = $run->steps()->where('step_id', $step->id)->sole()->planned_at;
        $attributes = [TaskField::DUE_DATE->value => $due->toDateTimeString()];
        if ($step->notes !== '') {
            $attributes[TaskField::DESCRIPTION->value] = '<p>'.nl2br(e($step->notes)).'</p>';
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

        return $step->policy === 'expire' ? $run->steps()->where('step_id', $steps[$index + 1]->id)->sole()->planned_at : null;
    }
}

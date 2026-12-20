<?php

declare(strict_types=1);

namespace App\Actions\Task;

use App\Enums\CustomAttributes\TaskField;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use App\Models\Task;
use App\Models\User;
use App\Support\CurrentWorkspace;
use Relaticle\CustomAttributes\Enums\OptionCategory;

final readonly class CompleteTask
{
    public function __construct(private CurrentWorkspace $current, private ChangeTask $change) {}

    public function execute(User $user, Task $task): void
    {
        abort_unless($user->can('update', $task), 403);

        $this->current->within($task->workspace_id, function () use ($user, $task): void {
            /** @var CustomAttribute|null $status */
            $status = CustomAttribute::query()
                ->with('options')
                ->forEntity(Task::class)
                ->where('code', TaskField::STATUS)
                ->first();

            $completed = $status?->optionsInCategory(OptionCategory::Completed)->first();

            abort_unless(
                $status instanceof CustomAttribute && $completed instanceof CustomAttributeOption,
                422,
                __('This workspace has no completed task status.'),
            );

            $actor = (clone $user)->setRelation('currentWorkspace', $this->current->get());
            $this->change->execute($actor, $task, static function (Task $locked) use ($status, $completed): void {
                $locked->saveCustomAttributeValue($status, $completed->getKey());
            });
        });
    }
}

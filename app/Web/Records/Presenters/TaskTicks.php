<?php

declare(strict_types=1);

namespace App\Web\Records\Presenters;

use App\Enums\CrmEntity;
use App\Enums\CustomAttributes\TaskField;
use App\Models\CustomAttribute;
use App\Models\Task;
use App\Models\Workspace;
use App\Support\CustomAttributes\WorkspaceCustomAttributes;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * What the tick in front of a task on a phone shows.
 */
final readonly class TaskTicks
{
    public function __construct(private WorkspaceCustomAttributes $attributes) {}

    /**
     * The tasks that are done or late, or null when no status of the workspace means done.
     *
     * @param  Collection<int, covariant mixed>  $records
     * @return array{done: list<string>, late: list<string>}|null
     */
    public function of(Workspace $workspace, Collection $records): ?array
    {
        $attributes = $this->attributes->forEntity($workspace, CrmEntity::Task->value)->where('active', true)->keyBy('code');
        $status = $attributes->get(TaskField::STATUS->value);
        $due = $attributes->get(TaskField::DUE_DATE->value);
        $finished = $status?->terminalOptionIds() ?? [];

        if (! $status instanceof CustomAttribute || $finished === []) {
            return null;
        }

        [$done, $open] = $records->whereInstanceOf(Task::class)->partition(static fn (Task $task): bool => in_array((string) $task->getCustomAttributeValue($status), $finished, true));

        $isLate = static function (Task $task) use ($due): bool {
            $date = $due instanceof CustomAttribute ? $task->getCustomAttributeValue($due) : null;

            return $date instanceof CarbonInterface && $date->isPast();
        };
        $ids = static fn (Collection $tasks): array => array_values($tasks->map(static fn (Task $task): string => (string) $task->getKey())->all());

        return ['done' => $ids($done), 'late' => $ids($open->filter($isLate))];
    }
}

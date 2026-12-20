<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Queries;

use App\Models\Scopes\WorkspaceScope;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\Relation;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\SequenceVersion;

final readonly class RunProgressQuery
{
    /** @return array<string, mixed> */
    public function forUser(User $user, Enrollment $enrollment): array
    {
        $workspaceId = $user->currentWorkspace->id;
        $bound = static function (Relation $relation) use ($workspaceId): void {
            $relation->getQuery()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspaceId);
        };
        $row = Enrollment::query()->visibleTo($user)->with(['run' => $bound, 'run.steps' => $bound, 'run.events' => $bound])->findOrFail($enrollment->id);
        $version = SequenceVersion::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspaceId)
            ->where('sequence_id', $row->sequence_id)->findOrFail($row->run->version_id);
        $steps = $row->input()->steps($version->definition);
        $members = User::query()->inWorkspace($workspaceId)
            ->whereKey(array_filter([$row->owner_id, ...array_column($steps, 'assigneeId'), ...$row->run->events->pluck('actor_id')]))
            ->pluck('name', 'id');

        return [
            'state' => $row->run->state,
            'currentStep' => $row->run->step_id,
            'expectedEvent' => $row->run->expected_event,
            'wakeAt' => $row->run->wake_at,
            'version' => $version->ordinal,
            'zone' => $version->definition->timezone,
            'members' => $members,
            'events' => $row->run->events->sortBy([['occurred_at', 'asc'], ['id', 'asc']]),
            'steps' => $steps,
            'dates' => $row->run->steps->keyBy('step_id'),
            'canResolve' => $row->owner_id === $user->id && $user->can('create', Task::class),
        ];
    }
}

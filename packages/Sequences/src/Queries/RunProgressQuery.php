<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Queries;

use App\Models\Scopes\WorkspaceScope;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Relaticle\Sequences\Data\PreparedStep;
use Relaticle\Sequences\Data\VariableContext;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Models\SequenceVersion;

final readonly class RunProgressQuery
{
    public function __construct(private EnrollmentPreviewQuery $previews) {}

    /** @return list<string> */
    public function forRecord(User $user, Model $record): array
    {
        if ($user->cannot('viewAny', Sequence::class)) {
            return [];
        }
        $query = Enrollment::query()->visibleTo($user);
        if ($record instanceof Task) {
            $query->whereHas('reminders', static fn (Builder $links): Builder => $links
                ->where('task_id', $record->id)
                ->where(static fn (Builder $link): Builder => $link->whereNull('closed_at')->orWhere('cancellation_pending', true)));
        } else {
            $query->whereNull('ended_at')->where('target_type', $record->getMorphClass())->where('target_id', $record->getKey());
        }

        return array_values($query->whereRelation('run', 'state', '!=', 'pending')->pluck('id')->all());
    }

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
            ->whereKey(array_filter([$row->owner_id, ...array_values($row->assignments ?? []), ...array_column($steps, 'assigneeId'), ...$row->run->events->pluck('actor_id')]))
            ->pluck('name', 'id');

        $prepared = array_filter(array_map(
            static fn (array $stored, string $stepId): ?PreparedStep => isset($stored['revision']) ? PreparedStep::fromArray($stepId, $stored) : null,
            $row->prepared ?? [], array_keys($row->prepared ?? []),
        ));
        $prepared = array_column($prepared, null, 'stepId');
        $target = $row->target;
        $canPreview = ! $row->ended_at && count($prepared) < count($steps) && $target && $user->can('view', $target) && (! $row->recipient || $user->can('view', $row->recipient));

        return [
            'prepared' => $prepared,
            'previews' => $canPreview ? array_diff_key($this->previews->personalized($user, VariableContext::forRun(
                $row, User::query()->inWorkspace($workspaceId)->find($row->owner_id), $version->definition->timezone, $steps,
            ), $steps)[0], $prepared) : [],
            'hold' => $row->heldStep(),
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

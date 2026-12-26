<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Enums\WorkspaceCapability;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use Illuminate\Support\Arr;
use Relaticle\Sequences\Data\Step;
use Relaticle\Sequences\Exceptions\ExecutionRefused;
use Relaticle\Sequences\Execution\Models\Run;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\SequenceVersion;
use Relaticle\Sequences\Queries\AuthorityQuery;

final readonly class CheckExecution
{
    public function __construct(private AuthorityQuery $authority) {}

    public function execute(User $actor, Enrollment $enrollment, string $stepId): void
    {
        $workspace = $actor->currentWorkspace;
        abort_unless($workspace && $workspace->id === $enrollment->workspace_id, 403);

        $row = Enrollment::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspace->id)->findOrFail($enrollment->id);
        $run = Run::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspace->id)->findOrFail($row->run_id);
        $version = SequenceVersion::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspace->id)
            ->where('sequence_id', $row->sequence_id)->findOrFail($run->version_id);
        $step = Arr::first($version->definition->steps, static fn (Step $step): bool => $step->id === $stepId);
        $owner = $row->owner_id === null ? null : User::query()->memberOf($workspace)->find($row->owner_id);

        $reason = match (true) {
            $row->ended_at !== null, $run->step_id !== $stepId, ! $step instanceof Step, ! $step->isUnattended() => 'step',
            $owner?->hasWorkspaceCapability($workspace->id, WorkspaceCapability::RecordsCreate) !== true => 'owner',
            default => $this->authority->executionRefusal($version, $row, $owner, $step),
        };

        throw_if($reason !== null, ExecutionRefused::class, (string) $reason);
    }
}

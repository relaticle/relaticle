<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Policies;

use App\Contracts\Entitlements;
use App\Enums\WorkspaceCapability;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Models\Workspace;
use App\Policies\Concerns\ChecksWorkspaceCapability;
use Relaticle\Sequences\Enums\SequenceAccess;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Queries\AuthorityQuery;

final readonly class SequencePolicy
{
    use ChecksWorkspaceCapability;

    public function __construct(private Entitlements $entitlements) {}

    // A workspace whose plan ended keeps reading and stopping what it started.
    public function viewAny(User $user): bool
    {
        $workspace = $user->currentWorkspace;

        return $workspace instanceof Workspace && $this->allowsInCurrentWorkspace($user, WorkspaceCapability::RecordsView)
            && ($this->entitlements->allowsSequences($workspace) || $this->everEnrolled($workspace));
    }

    /** Anything beyond reading and stopping, which only a workspace with Sequences in its plan does. */
    public function operate(User $user): bool
    {
        return $this->allows($user, WorkspaceCapability::RecordsView);
    }

    public function view(User $user, Sequence $sequence): bool
    {
        return $this->viewAny($user) && $this->holds($user, $sequence, SequenceAccess::View);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, WorkspaceCapability::RecordsCreate);
    }

    public function update(User $user, Sequence $sequence): bool
    {
        return $this->allows($user, WorkspaceCapability::RecordsUpdate) && $this->holds($user, $sequence, SequenceAccess::Edit);
    }

    public function delete(User $user, Sequence $sequence): bool
    {
        return $this->allows($user, WorkspaceCapability::RecordsDelete) && $this->holds($user, $sequence, SequenceAccess::Edit);
    }

    public function enroll(User $user, Sequence $sequence): bool
    {
        return $this->allows($user, WorkspaceCapability::RecordsCreate) && $this->holds($user, $sequence, SequenceAccess::Enroll);
    }

    public function share(User $user, Sequence $sequence): bool
    {
        return $this->update($user, $sequence);
    }

    /** Stopping everyone in the sequence. It asks for no plan. */
    public function stop(User $user, Sequence $sequence): bool
    {
        return $this->allowsInCurrentWorkspace($user, WorkspaceCapability::RecordsUpdate) && $this->holds($user, $sequence, SequenceAccess::Edit);
    }

    /** A change to every run of the sequence. */
    public function changeRuns(User $user, Sequence $sequence, string $event): bool
    {
        return $event === Enrollment::STOPPED ? $this->stop($user, $sequence) : $this->enroll($user, $sequence) && $this->update($user, $sequence);
    }

    /** A change to the runs the member owns. An owner stops their own whatever access is left, also after the plan ended. */
    public function changeOwnRuns(User $user, Sequence $sequence, string $event): bool
    {
        return $event === Enrollment::STOPPED ? $this->viewAny($user) : $this->enroll($user, $sequence);
    }

    public function activate(User $user, Sequence $sequence): bool
    {
        return $this->update($user, $sequence) && $this->allowsInCurrentWorkspace($user, AuthorityQuery::ACTIVATES);
    }

    private function holds(User $user, Sequence $sequence, SequenceAccess $level): bool
    {
        return $sequence->workspace_id === $user->currentWorkspace?->getKey() && $sequence->accessFor($user)->covers($level);
    }

    private function allows(User $user, WorkspaceCapability $capability): bool
    {
        $workspace = $user->currentWorkspace;

        return $workspace instanceof Workspace && $this->allowsInCurrentWorkspace($user, $capability)
            && $this->entitlements->allowsSequences($workspace);
    }

    private function everEnrolled(Workspace $workspace): bool
    {
        return Enrollment::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspace->getKey())->exists();
    }
}

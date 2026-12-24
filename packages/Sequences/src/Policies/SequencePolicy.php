<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Policies;

use App\Contracts\Entitlements;
use App\Enums\WorkspaceCapability;
use App\Models\User;
use App\Models\Workspace;
use App\Policies\Concerns\ChecksWorkspaceCapability;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Queries\AuthorityQuery;

final readonly class SequencePolicy
{
    use ChecksWorkspaceCapability;

    public function __construct(private Entitlements $entitlements) {}

    public function viewAny(User $user): bool
    {
        return $this->allows($user, WorkspaceCapability::RecordsView);
    }

    public function view(User $user, Sequence $sequence): bool
    {
        return $sequence->workspace_id === $user->currentWorkspace?->getKey() && $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, WorkspaceCapability::RecordsCreate);
    }

    public function update(User $user, Sequence $sequence): bool
    {
        return $sequence->workspace_id === $user->currentWorkspace?->getKey()
            && $this->allows($user, WorkspaceCapability::RecordsUpdate);
    }

    public function activate(User $user, Sequence $sequence): bool
    {
        return $this->update($user, $sequence) && $this->allowsInCurrentWorkspace($user, AuthorityQuery::ACTIVATES);
    }

    private function allows(User $user, WorkspaceCapability $capability): bool
    {
        $workspace = $user->currentWorkspace;

        return $workspace instanceof Workspace && $this->allowsInCurrentWorkspace($user, $capability)
            && $this->entitlements->allowsSequences($workspace);
    }
}

<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Policies;

use App\Enums\WorkspaceCapability;
use App\Models\User;
use App\Policies\Concerns\ChecksWorkspaceCapability;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Queries\AuthorityQuery;

final readonly class SequencePolicy
{
    use ChecksWorkspaceCapability;

    public function viewAny(User $user): bool
    {
        return $this->allowsInCurrentWorkspace($user, WorkspaceCapability::RecordsView);
    }

    public function view(User $user, Sequence $sequence): bool
    {
        return $sequence->workspace_id === $user->currentWorkspace?->getKey() && $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->allowsInCurrentWorkspace($user, WorkspaceCapability::RecordsCreate);
    }

    public function update(User $user, Sequence $sequence): bool
    {
        return $sequence->workspace_id === $user->currentWorkspace?->getKey()
            && $this->allowsInCurrentWorkspace($user, WorkspaceCapability::RecordsUpdate);
    }

    public function activate(User $user, Sequence $sequence): bool
    {
        return $this->update($user, $sequence) && $this->allowsInCurrentWorkspace($user, AuthorityQuery::ACTIVATES);
    }
}

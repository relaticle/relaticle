<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Relaticle\Sequences\Models\Sequence;

final readonly class LockSequence
{
    public function execute(User $user, Sequence $sequence, int $expectedRevision): Sequence
    {
        abort_unless($user->can('update', $sequence), 403);

        $current = Sequence::query()->withoutGlobalScope(WorkspaceScope::class)
            ->where('workspace_id', $user->currentWorkspace->getKey())
            ->whereKey($sequence->getKey())->lockForUpdate()->firstOrFail();

        if ($current->revision !== $expectedRevision) {
            throw ValidationException::withMessages(['revision' => __('sequences::editor.conflict')]);
        }

        return $current;
    }
}

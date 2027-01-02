<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Models\SequenceSuppression;
use Relaticle\Sequences\Queries\AuthorityQuery;

final readonly class LiftSuppression
{
    public function execute(User $user, string $suppressionId): bool
    {
        $workspace = $user->currentWorkspace;
        $actor = $workspace === null ? null : User::query()->memberOf($workspace)->find($user->id);
        $actor?->setRelation('currentWorkspace', $workspace);
        abort_unless($actor && $actor->can('operate', Sequence::class) && $actor->hasWorkspaceCapability($workspace->id, AuthorityQuery::ACTIVATES), 403);

        return SequenceSuppression::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspace->id)
            ->live()->whereNot('reason', SequenceSuppression::UNSUBSCRIBED)->whereKey($suppressionId)->update(['lifted_by' => $actor->id, 'lifted_at' => now()]) === 1;
    }
}

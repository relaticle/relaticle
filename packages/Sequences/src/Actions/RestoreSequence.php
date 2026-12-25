<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Relaticle\Sequences\Models\Sequence;

final readonly class RestoreSequence
{
    public function execute(User $user, Sequence $sequence): Sequence
    {
        abort_unless($user->can('update', $sequence), 403);

        return DB::transaction(static function () use ($user, $sequence): Sequence {
            $current = Sequence::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $user->currentWorkspace->getKey())
                ->lockForUpdate()->findOrFail($sequence->getKey());
            if ($current->archived_at !== null) {
                $current->update(['archived_at' => null, 'revision' => $current->revision + 1]);
            }

            return $current;
        });
    }
}

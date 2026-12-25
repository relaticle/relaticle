<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Relaticle\Sequences\Models\Sequence;

final readonly class ArchiveSequence
{
    public function __construct(private StopAllRuns $stop) {}

    public function execute(User $user, Sequence $sequence, bool $stopRuns): Sequence
    {
        abort_unless($user->can('update', $sequence), 403);

        return DB::transaction(function () use ($user, $sequence, $stopRuns): Sequence {
            $current = Sequence::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $user->currentWorkspace->getKey())
                ->lockForUpdate()->findOrFail($sequence->getKey());
            if ($current->archived_at === null) {
                $current->update(['archived_at' => now(), 'enabled' => false, 'revision' => $current->revision + 1]);
            }
            if ($stopRuns) {
                $this->stop->execute($user, $current, (string) __('sequences::library.archived_reason'));
            }

            return $current;
        });
    }
}

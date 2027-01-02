<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Relaticle\Sequences\Models\Sequence;

final readonly class ArchiveSequence
{
    public function __construct(private StopAllRuns $stop) {}

    public function execute(User $user, Sequence $sequence, bool $stopRuns, ?int $revision = null): Sequence
    {
        abort_unless($user->can('update', $sequence), 403);

        return DB::transaction(function () use ($user, $sequence, $stopRuns, $revision): Sequence {
            $current = Sequence::query()->visibleTo($user)->lockForUpdate()->findOrFail($sequence->id);
            if ($current->archived_at === null) {
                $current->refuseStale($revision);
                $current->update(['archived_at' => now(), 'enabled' => false, 'revision' => $current->revision + 1]);
            }
            if ($stopRuns) {
                $this->stop->execute($user, $current, (string) __('sequences::library.archived_reason'));
            }

            return $current;
        });
    }
}

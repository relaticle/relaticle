<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Relaticle\Sequences\Models\Sequence;

final readonly class RestoreSequence
{
    public function execute(User $user, Sequence $sequence, ?int $revision = null): Sequence
    {
        abort_unless($user->can('update', $sequence), 403);

        return DB::transaction(static function () use ($user, $sequence, $revision): Sequence {
            $current = Sequence::query()->visibleTo($user)->lockForUpdate()->findOrFail($sequence->id);
            if ($current->archived_at !== null) {
                $current->refuseStale($revision);
                $current->update(['archived_at' => null, 'revision' => $current->revision + 1]);
            }

            return $current;
        });
    }
}

<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\Favorite;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Relaticle\Sequences\Models\Sequence;

final readonly class DeleteSequence
{
    public function execute(User $user, Sequence $sequence, ?int $revision = null): void
    {
        abort_unless($user->can('delete', $sequence), 403);

        DB::transaction(static function () use ($user, $sequence, $revision): void {
            $current = Sequence::query()->visibleTo($user)->lockForUpdate()->findOrFail($sequence->id);
            $current->refuseStale($revision);
            // The history of the people in it hangs on its versions.
            throw_if($current->published_version_id !== null, ValidationException::withMessages(['sequence_id' => __('sequences::library.delete_published')]));
            Favorite::query()->withoutGlobalScopes()->forRecord($current)->delete();
            $current->delete();
        });
    }
}

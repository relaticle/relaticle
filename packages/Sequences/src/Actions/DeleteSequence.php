<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Models\SequenceVersion;

final readonly class DeleteSequence
{
    public function execute(User $user, Sequence $sequence): void
    {
        abort_unless($user->can('delete', $sequence), 403);

        DB::transaction(static function () use ($user, $sequence): void {
            $workspaceId = $user->currentWorkspace->getKey();
            $current = Sequence::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspaceId)->lockForUpdate()->findOrFail($sequence->getKey());
            // The history of the people in it hangs on its versions.
            $published = SequenceVersion::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspaceId)->where('sequence_id', $current->getKey())->exists();
            throw_if($published, ValidationException::withMessages(['sequence_id' => __('sequences::library.delete_published')]));
            $current->delete();
        });
    }
}

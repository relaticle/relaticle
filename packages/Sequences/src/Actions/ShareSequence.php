<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Enums\CreationSource;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Support\CurrentSource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Relaticle\Sequences\Enums\SequenceAccess;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Models\SequenceMember;
use Relaticle\Sequences\Models\TriggerSwitch;

final readonly class ShareSequence
{
    public function __construct(private WithdrawLostAutomaticStart $withdraw) {}

    /** @param  array<string, string>  $members  the level each listed member gets, by user id. A member left out has only the level of the workspace. */
    public function execute(User $user, Sequence $sequence, SequenceAccess $access, array $members): Sequence
    {
        abort_unless(CurrentSource::get() === CreationSource::WEB && $user->can('share', $sequence), 403);
        $workspace = $user->currentWorkspace;
        $known = User::query()->memberOf($workspace)->whereKey(array_keys($members))->pluck('id')->all();
        Validator::make(['members' => $members, 'ids' => array_keys($members)], [
            'members.*' => [Rule::enum(SequenceAccess::class)->only(SequenceAccess::grantable())],
            'ids.*' => [Rule::in($known)],
        ], ['ids.*.in' => __('sequences::work.member')])->validate();

        return DB::transaction(function () use ($user, $workspace, $sequence, $access, $members): Sequence {
            $current = Sequence::query()->visibleTo($user)->lockForUpdate()->findOrFail($sequence->id);
            $current->update(['access' => $access]);
            $rows = SequenceMember::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspace->getKey())->where('sequence_id', $current->getKey());
            (clone $rows)->whereNotIn('user_id', array_keys($members))->delete();
            foreach ($members as $id => $level) {
                SequenceMember::query()->withoutGlobalScope(WorkspaceScope::class)->updateOrCreate(
                    ['sequence_id' => $current->getKey(), 'user_id' => $id], ['workspace_id' => $workspace->getKey(), 'access' => $level]);
            }
            $current->unsetRelation('members');
            throw_unless($current->accessFor($user)->covers(SequenceAccess::Edit), ValidationException::withMessages(['access' => __('sequences::library.keeps_own_access')]));
            TriggerSwitch::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspace->getKey())->where('sequence_id', $current->getKey())
                ->whereNotNull('automatic_at')->distinct()->pluck('automatic_by')->each(fn (string $memberId) => $this->withdraw->execute($workspace, $memberId));

            return $current;
        });
    }
}

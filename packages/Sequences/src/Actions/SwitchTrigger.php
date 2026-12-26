<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Enums\CreationSource;
use App\Models\Scopes\WorkspaceScope;
use App\Models\Task;
use App\Models\User;
use App\Support\CurrentSource;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Relaticle\Sequences\Data\Trigger;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Models\SequenceVersion;
use Relaticle\Sequences\Models\TriggerSwitch;
use Relaticle\Sequences\Queries\EntryQuery;

final readonly class SwitchTrigger
{
    public function __construct(private EntryQuery $entry) {}

    public function execute(User $user, SequenceVersion $version, string $mode): ?TriggerSwitch
    {
        $workspace = $user->currentWorkspace;
        abort_unless($workspace && CurrentSource::get() === CreationSource::WEB && in_array($mode, [Trigger::OFF, Trigger::REVIEW, Trigger::AUTOMATIC], true), 403);

        return DB::transaction(function () use ($user, $workspace, $version, $mode): ?TriggerSwitch {
            $actor = User::query()->memberOf($workspace)->findOrFail($user->id)->setRelation('currentWorkspace', $workspace);
            $version = SequenceVersion::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspace->id)->findOrFail($version->id);
            $sequence = Sequence::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspace->id)
                ->lockForUpdate()->findOrFail($version->sequence_id);
            abort_unless($actor->can('activate', $sequence) && $actor->can('create', Task::class), 403);
            $trigger = $version->definition->trigger;
            throw_unless($sequence->published_version_id === $version->id && $trigger instanceof Trigger,
                ValidationException::withMessages(['trigger' => __('sequences::trigger.stale')]));

            $switch = TriggerSwitch::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspace->id)
                ->where('version_id', $version->id)->lockForUpdate()->first();
            if ($mode === Trigger::OFF) {
                if ($switch?->off_at === null) {
                    $switch?->update(['off_at' => now(), 'off_by' => $actor->id]);
                }

                return $switch;
            }
            // A trigger nobody can evaluate as proposes nothing, so turning it on again starts it afresh as the actor.
            $on = $switch instanceof TriggerSwitch && $switch->off_at === null && $this->entry->actors($workspace, $switch)[1] instanceof User;
            throw_if($mode === Trigger::AUTOMATIC && ! $on, ValidationException::withMessages(['trigger' => __('sequences::trigger.review_first')]));
            // A trigger that stays on keeps the moment it went live: only a fresh start draws a new line under old changes.
            $state = $mode === Trigger::AUTOMATIC
                ? ['automatic_by' => $actor->id, 'automatic_at' => now()]
                : ['automatic_by' => null, 'automatic_at' => null, 'off_at' => null, 'off_by' => null, ...($on ? [] : ['owner_id' => $actor->id, 'live_since' => now()])];

            return TriggerSwitch::query()->withoutGlobalScope(WorkspaceScope::class)->updateOrCreate(['version_id' => $version->id], [
                'workspace_id' => $workspace->id, 'sequence_id' => $sequence->id, 'entity' => $trigger->entity, 'event' => $trigger->event,
                'field' => $trigger->field, 'value' => $trigger->value, 'imports' => $trigger->imports, 'mailbox' => $trigger->mailbox,
                ...($switch instanceof TriggerSwitch ? [] : ['owner_id' => $actor->id, 'live_since' => now()]), ...$state,
            ]);
        });
    }
}

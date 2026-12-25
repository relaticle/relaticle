<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Queries;

use App\Enums\CreationSource;
use App\Enums\CrmEntity;
use App\Models\Scopes\WorkspaceScope;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Builder;
use Relaticle\Sequences\Data\Trigger;
use Relaticle\Sequences\Models\Proposal;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Models\TriggerSwitch;

final readonly class EntryQuery
{
    public const int LISTED = 25;

    /**
     * @return array{state: string, version_id: ?string, by: ?string, at: ?string, starter: ?string, fallback: bool, accepting: bool, open: int, canSwitch: bool, note: string}
     */
    public function state(User $user, Sequence $sequence): array
    {
        abort_unless($user->can('viewAny', Sequence::class) && $sequence->workspace_id === $user->currentWorkspace->getKey(), 403);
        $version = $sequence->publishedVersion;
        $trigger = $version?->definition->trigger;
        $switch = $trigger instanceof Trigger ? TriggerSwitch::query()->withoutGlobalScope(WorkspaceScope::class)
            ->where('workspace_id', $sequence->workspace_id)->where('version_id', $version->id)->first() : null;
        $mode = $trigger instanceof Trigger ? ($switch?->mode() ?? Trigger::OFF) : 'none';
        [$starter, $viewer] = $switch instanceof TriggerSwitch && $mode !== Trigger::OFF ? $this->actors($user->currentWorkspace, $switch) : [null, null];
        $state = match (true) {
            ! $switch instanceof TriggerSwitch, $mode === Trigger::OFF => $mode,
            ! $viewer instanceof User => 'blocked',
            $switch->fellBack(), $mode === Trigger::AUTOMATIC && ! $starter instanceof User => 'fallback',
            default => $mode,
        };
        [$actor, $at] = match ($state) {
            'none' => [null, null],
            Trigger::OFF => [$switch?->off_by, $switch?->off_at],
            Trigger::AUTOMATIC => [$switch?->automatic_by, $switch?->automatic_at],
            'fallback' => [$switch?->automatic_by, $switch?->live_since],
            default => [$switch?->owner_id, $switch?->live_since],
        };
        $name = $actor === null ? null : User::query()->whereKey($actor)->value('name');
        $by = $actor === null ? null : (string) ($name ?? __('sequences::sequences.former_member'));

        return [
            'state' => $state,
            'version_id' => $version?->id,
            'by' => $by,
            'at' => $at?->toIso8601String(),
            'starter' => $state === Trigger::AUTOMATIC ? $by : null,
            'fallback' => $state === 'fallback',
            'accepting' => $sequence->enabled,
            'open' => $this->open($user, $sequence)->count(),
            'canSwitch' => $user->can('activate', $sequence) && $user->can('create', Task::class),
            'note' => (string) __("sequences::trigger.agent_$state", ['name' => $by]),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function proposals(User $user, Sequence $sequence): array
    {
        $rows = $this->open($user, $sequence)->with('target', 'recipient')->orderBy('id')->limit(self::LISTED)->get();

        return array_values($rows->map(fn (Proposal $row): array => [
            'id' => $row->id,
            'source_type' => $row->target_type,
            'source_id' => $row->target_id,
            'name' => $row->target?->getAttribute(CrmEntity::from($row->target_type)->titleColumn()),
            'recipient_id' => $row->recipient_id,
            'matched_at' => $row->matched_at->toIso8601String(),
            'reason' => $this->reason($row),
            'unclear' => $row->unclear,
            'unclear_note' => $row->unclear === null ? null : $this->unclear($row),
        ])->all());
    }

    /** @return Builder<Proposal> */
    public function open(User $user, Sequence $sequence): Builder
    {
        return Proposal::query()->visibleTo($user)->where('sequence_id', $sequence->id)->where('state', Proposal::OPEN);
    }

    public function reason(Proposal $row): string
    {
        $detail = $row->detail;
        $entity = CrmEntity::from($row->target_type);
        if ($detail['event'] === Trigger::CREATED) {
            return (string) __('sequences::trigger.reason_created', ['entity' => $entity->label()]);
        }
        [$workspace, $type] = [$row->workspace_id, $row->target_type];
        $choice = once(static fn (): array => Trigger::choices($workspace, $type))[$detail['field']] ?? null;

        return (string) __('sequences::trigger.reason_changed', [
            'field' => $choice['label'] ?? $detail['field'], 'value' => $choice['options'][$detail['to']] ?? $detail['to'],
        ]);
    }

    public function origin(Proposal $row): string
    {
        $source = CreationSource::tryFrom($row->detail['source'])?->getLabel() ?? $row->detail['source'];
        $actor = $row->detail['actor_id'] === null ? null : User::query()->whereKey($row->detail['actor_id'])->value('name');

        return (string) ($actor === null ? __('sequences::trigger.via', ['source' => $source]) : __('sequences::trigger.via_by', ['source' => $source, 'name' => $actor]));
    }

    public function unclear(Proposal $row): string
    {
        $reasons = $row->detail['reasons'] ?? [];

        return $row->unclear === 'preview' && $reasons !== [] ? implode(' ', $reasons) : (string) __("sequences::trigger.unclear_$row->unclear");
    }

    /** @return array{?User, ?User} the member a clear match starts as, and the member its filter and preview are read as */
    public function actors(Workspace $workspace, TriggerSwitch $switch): array
    {
        $starter = $switch->mode() === Trigger::AUTOMATIC ? $this->starter($workspace, $switch->automatic_by, $switch) : null;

        return [$starter, $starter ?? $this->starter($workspace, $switch->owner_id, $switch)];
    }

    // The person a trigger acts as must still be able to start a run by hand.
    public function starter(Workspace $workspace, ?string $id, TriggerSwitch $switch): ?User
    {
        $member = $id === null ? null : User::query()->memberOf($workspace)->find($id);
        $member?->forceFill(['current_workspace_id' => $workspace->id])->setRelation('currentWorkspace', $workspace);

        $sequence = Sequence::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspace->id)->find($switch->sequence_id);

        return $member && $sequence && $member->can('enroll', $sequence) && $member->can('viewAny', CrmEntity::from($switch->entity)->model()) ? $member : null;
    }
}

<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Models\Workspace;
use Relaticle\Sequences\Models\TriggerSwitch;
use Relaticle\Sequences\Queries\EntryQuery;

final readonly class WithdrawLostAutomaticStart
{
    public function __construct(private EntryQuery $entry, private WithdrawAutomaticStart $withdraw) {}

    // A role can be lowered and restored between two matches, so the role change itself has to withdraw.
    public function execute(Workspace $workspace, string $memberId): void
    {
        TriggerSwitch::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspace->id)
            ->where('automatic_by', $memberId)->whereNotNull('automatic_at')->get()
            ->reject(fn (TriggerSwitch $switch): bool => $this->entry->starter($workspace, $memberId, $switch->entity) instanceof User)
            ->each(fn (TriggerSwitch $switch) => $this->withdraw->execute($workspace->id, $memberId, $switch->version_id));
    }
}

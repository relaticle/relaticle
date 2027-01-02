<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\Scopes\WorkspaceScope;
use Illuminate\Database\Eloquent\Builder;
use Relaticle\Sequences\Models\TriggerSwitch;

final readonly class WithdrawAutomaticStart
{
    // Getting the right back restores nothing: automatic_by stays to say whose choice it was.
    public function execute(string $workspaceId, string $memberId, ?string $versionId = null): void
    {
        TriggerSwitch::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspaceId)
            ->where('automatic_by', $memberId)->whereNotNull('automatic_at')
            ->when($versionId !== null, static fn (Builder $query): Builder => $query->where('version_id', $versionId))
            ->update(['automatic_at' => null]);
    }
}

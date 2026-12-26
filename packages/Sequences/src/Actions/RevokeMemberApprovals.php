<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\Scopes\WorkspaceScope;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Relaticle\Sequences\Models\MailboxConsent;
use Relaticle\Sequences\Models\PlanApproval;
use Relaticle\Sequences\Models\SequenceMember;

final readonly class RevokeMemberApprovals
{
    public function execute(Workspace $workspace, string $memberId, ?string $removedBy): void
    {
        DB::transaction(static function () use ($workspace, $memberId, $removedBy): void {
            $stamp = ['revoked_at' => now(), 'revoked_by' => $removedBy];
            PlanApproval::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspace->id)
                ->where('activated_by', $memberId)->whereNull('revoked_at')->update($stamp);
            MailboxConsent::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspace->id)
                ->where('user_id', $memberId)->whereNull('revoked_at')->update($stamp);
            // Someone who joins again starts with what everyone in the workspace has.
            SequenceMember::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspace->id)->where('user_id', $memberId)->delete();
        });
    }
}

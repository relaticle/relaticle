<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Enums\CreationSource;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Support\CurrentSource;
use Illuminate\Support\Facades\DB;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\Sequences\Models\MailboxConsent;
use Relaticle\Sequences\Models\PlanApproval;
use Relaticle\Sequences\Models\Sequence;

final readonly class RevokeApproval
{
    public function execute(User $user, PlanApproval|MailboxConsent $approval): void
    {
        $workspace = $user->currentWorkspace;
        abort_unless($workspace && CurrentSource::get() === CreationSource::WEB, 403);

        DB::transaction(static function () use ($user, $workspace, $approval): void {
            $actor = User::query()->memberOf($workspace)->findOrFail($user->id)->setRelation('currentWorkspace', $workspace);
            $stored = $approval::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspace->id)
                ->lockForUpdate()->findOrFail($approval->id);
            $sequence = Sequence::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspace->id)->findOrFail($stored->sequence_id);
            $ownsMailbox = $stored instanceof MailboxConsent && ($stored->user_id === $actor->id || ConnectedAccount::query()
                ->where('workspace_id', $workspace->id)->where('user_id', $actor->id)->whereKey($stored->connected_account_id)->exists());
            abort_unless(($ownsMailbox && $actor->can('viewAny', Sequence::class)) || $actor->can('activate', $sequence), 403);

            if ($stored->revoked_at === null) {
                $stored->update(['revoked_at' => now(), 'revoked_by' => $actor->id]);
            }
        });
    }
}

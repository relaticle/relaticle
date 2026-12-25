<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Actions\Notifications\RefreshNotificationBell;
use App\Enums\CreationSource;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Support\CurrentSource;
use Illuminate\Support\Facades\DB;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\Sequences\Models\MailboxConsent;
use Relaticle\Sequences\Models\MailboxRequest;
use Relaticle\Sequences\Models\Sequence;

final readonly class ConsentToMailbox
{
    public function __construct(private RefreshNotificationBell $bell) {}

    public function execute(User $user, Sequence $sequence, ConnectedAccount $mailbox): MailboxConsent
    {
        $workspace = $user->currentWorkspace;
        abort_unless($workspace && CurrentSource::get() === CreationSource::WEB, 403);

        return DB::transaction(function () use ($user, $workspace, $sequence, $mailbox): MailboxConsent {
            $actor = User::query()->memberOf($workspace)->findOrFail($user->id)->setRelation('currentWorkspace', $workspace);
            $sequence = Sequence::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspace->id)
                ->lockForUpdate()->findOrFail($sequence->id);
            $mailbox = ConnectedAccount::query()->where('workspace_id', $workspace->id)->connected()->findOrFail($mailbox->id);
            abort_unless($actor->can('operate', Sequence::class) && $actor->can('view', $sequence) && $mailbox->user_id === $actor->id, 403);

            $key = ['workspace_id' => $workspace->id, 'sequence_id' => $sequence->id, 'connected_account_id' => $mailbox->id];
            $live = MailboxConsent::query()->withoutGlobalScope(WorkspaceScope::class)->where($key)->whereNull('revoked_at')->first();
            if ($live instanceof MailboxConsent && $live->user_id !== $actor->id) {
                $live->update(['revoked_at' => now(), 'revoked_by' => $actor->id]);
                $live = null;
            }

            // The holder also allows it in the sequence itself, which answers whoever asked in the Inbox.
            $asked = MailboxRequest::query()->withoutGlobalScope(WorkspaceScope::class)->where($key)->where('status', MailboxRequest::PENDING)
                ->update(['status' => MailboxRequest::ALLOWED, 'decided_at' => now(), 'decided_by' => $actor->id]);
            if ($asked > 0) {
                $this->bell->execute($actor);
            }

            return $live ?? MailboxConsent::query()->create([...$key, 'user_id' => $actor->id]);
        });
    }
}

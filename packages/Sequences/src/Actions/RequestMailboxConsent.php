<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Actions\Notifications\RefreshNotificationBell;
use App\Enums\CreationSource;
use App\Models\User;
use App\Support\CurrentSource;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\Sequences\Models\MailboxConsent;
use Relaticle\Sequences\Models\MailboxRequest;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Queries\MailboxChoiceQuery;
use Relaticle\Sequences\Queries\MembersQuery;

final readonly class RequestMailboxConsent
{
    public function __construct(private MembersQuery $members, private MailboxChoiceQuery $choices, private RefreshNotificationBell $bell) {}

    // Asks the holder of a mailbox once. A question that already waits is not asked again.
    public function execute(User $user, Sequence $sequence, ConnectedAccount $mailbox): void
    {
        $workspace = $user->currentWorkspace;
        abort_unless($workspace && CurrentSource::get() === CreationSource::WEB && $user->can('enroll', $sequence), 403);
        $holder = $this->choices->askable($sequence, $this->members->of($workspace)[1]->only([$mailbox->user_id]))->first();
        abort_unless($holder instanceof User && $holder->id !== $user->id
            && ConnectedAccount::query()->where('workspace_id', $workspace->id)->sendable()->whereKey($mailbox->id)->exists(), 403);
        $key = ['sequence_id' => $sequence->id, 'connected_account_id' => $mailbox->id];
        if (MailboxConsent::query()->where($key)->whereNull('revoked_at')->exists()) {
            return;
        }

        try {
            DB::transaction(static fn (): MailboxRequest => MailboxRequest::query()->create([
                ...$key, 'workspace_id' => $workspace->id, 'owner_id' => $holder->id, 'requester_id' => $user->id, 'status' => MailboxRequest::PENDING,
            ]));
        } catch (UniqueConstraintViolationException) {
            return;
        }
        $this->bell->execute($holder);
    }
}

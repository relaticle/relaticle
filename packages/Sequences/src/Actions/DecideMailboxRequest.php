<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Actions\Notifications\RefreshNotificationBell;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Relaticle\Sequences\Models\MailboxRequest;
use Relaticle\Sequences\Models\Sequence;

final readonly class DecideMailboxRequest
{
    public function __construct(private ConsentToMailbox $consent, private RefreshNotificationBell $bell) {}

    /** @param  MailboxRequest::ALLOWED|MailboxRequest::DENIED  $answer */
    public function execute(User $user, MailboxRequest $request, string $answer): bool
    {
        abort_unless($request->owner_id === $user->id && $request->workspace_id === $user->currentWorkspace?->id, 403);

        return DB::transaction(function () use ($user, $request, $answer): bool {
            // ConsentToMailbox locks the sequence before it settles a request, so this takes the same order.
            $sequence = Sequence::query()->lockForUpdate()->findOrFail($request->sequence_id);
            $decided = MailboxRequest::query()->whereKey($request->id)->where('status', MailboxRequest::PENDING)
                ->update(['status' => $answer, 'decided_at' => now(), 'decided_by' => $user->id]) === 1;
            if ($decided && $answer === MailboxRequest::ALLOWED) {
                $this->consent->execute($user, $sequence, $request->mailbox()->firstOrFail());
            }
            if ($decided) {
                $this->bell->execute($user);
            }

            return $decided;
        });
    }
}

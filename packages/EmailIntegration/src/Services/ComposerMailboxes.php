<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Services;

use App\Models\User;
use Illuminate\Support\Collection;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\EmailSignature;

/**
 * The mailboxes a member can write from in the current workspace, and their signatures.
 */
final readonly class ComposerMailboxes
{
    /**
     * @return Collection<int, ConnectedAccount>
     */
    public function all(User $user): Collection
    {
        return once(fn (): Collection => ConnectedAccount::query()
            ->where('user_id', $user->getKey())
            ->where('workspace_id', $user->current_workspace_id)
            ->connected()
            ->orderByDesc('is_default')
            ->oldest()
            ->get());
    }

    /**
     * The mailbox a new email starts from: one that can send, or else any, so the composer can ask for the permission.
     */
    public function first(User $user): ?ConnectedAccount
    {
        $mailboxes = $this->all($user);

        return $mailboxes->first(fn (ConnectedAccount $mailbox): bool => $mailbox->isSendable()) ?? $mailboxes->first();
    }

    /**
     * The id comes from the browser, so a mailbox of someone else is no mailbox at all.
     */
    public function find(User $user, ?string $id): ?ConnectedAccount
    {
        return $id === null ? null : $this->all($user)->first(fn (ConnectedAccount $mailbox): bool => (string) $mailbox->getKey() === $id);
    }

    public function defaultSignature(?ConnectedAccount $mailbox): ?EmailSignature
    {
        return $mailbox instanceof ConnectedAccount ? EmailSignature::query()->defaultFor((string) $mailbox->getKey())->first() : null;
    }

    public function signature(?ConnectedAccount $mailbox, ?string $id): ?EmailSignature
    {
        return $mailbox instanceof ConnectedAccount && filled($id)
            ? EmailSignature::query()->where('connected_account_id', $mailbox->getKey())->whereKey($id)->first()
            : null;
    }

    /**
     * @return array<string, string>
     */
    public function signatureNames(?ConnectedAccount $mailbox): array
    {
        return $mailbox instanceof ConnectedAccount
            ? EmailSignature::query()->where('connected_account_id', $mailbox->getKey())->pluck('name', 'id')->all()
            : [];
    }
}

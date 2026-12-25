<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Queries;

use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use Illuminate\Support\Collection;
use Relaticle\Sequences\Models\MailboxConsent;
use Relaticle\Sequences\Models\MailboxRequest;
use Relaticle\Sequences\Models\SequenceVersion;

final readonly class MailboxChoiceQuery
{
    public function __construct(private PlanTermsQuery $terms, private MembersQuery $members) {}

    /**
     * The mailboxes somebody can enroll from: their own, and the ones teammates allowed for this sequence. The other teammates can be asked.
     * A teammate who allowed nothing is shown by name only.
     *
     * @return array{own: list<array<string, mixed>>, teammates: list<array<string, mixed>>, ask: list<array<string, mixed>>}
     */
    public function for(User $user, SequenceVersion $version): array
    {
        if (! $version->definition->sendsMail()) {
            return ['own' => [], 'teammates' => [], 'ask' => []];
        }
        [, $owners] = $this->members->of($user->currentWorkspace);
        $sequence = ['workspace_id' => $version->workspace_id, 'sequence_id' => $version->sequence_id];
        $allowed = MailboxConsent::query()->withoutGlobalScope(WorkspaceScope::class)->where($sequence)->whereNull('revoked_at')->pluck('user_id', 'connected_account_id');
        $asked = MailboxRequest::query()->withoutGlobalScope(WorkspaceScope::class)->where($sequence)->where('status', MailboxRequest::PENDING)->pluck('connected_account_id');
        $mailboxes = new Collection($this->terms->senders($version->workspace_id, $owners))->map(static fn (array $sender): array => [
            'id' => $sender['mailbox_id'], 'user_id' => $sender['user_id'], 'name' => (string) $owners->get($sender['user_id'])?->name, 'address' => $sender['address'],
            'allowed' => $allowed->get($sender['mailbox_id']) === $sender['user_id'], 'asked' => $asked->contains($sender['mailbox_id']),
        ]);
        [$own, $others] = $mailboxes->partition(static fn (array $mailbox): bool => $mailbox['user_id'] === $user->id);
        [$teammates, $silent] = $others->sortBy('name')->partition(static fn (array $mailbox): bool => $mailbox['allowed']);

        return [
            'own' => array_values($own->all()),
            'teammates' => array_values($teammates->all()),
            'ask' => array_values($silent->whereNotIn('user_id', $teammates->pluck('user_id'))->sortByDesc('asked')->unique('user_id')->sortBy('name')
                ->map(static fn (array $mailbox): array => [...$mailbox, 'address' => null])->all()),
        ];
    }
}

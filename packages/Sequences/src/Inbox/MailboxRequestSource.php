<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Inbox;

use App\Contracts\Inbox\RequestSource;
use App\Data\InboxRequest;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Relaticle\EmailIntegration\EmailIntegrationServiceProvider;
use Relaticle\EmailIntegration\Enums\EmailAccountStatus;
use Relaticle\Sequences\Actions\DecideMailboxRequest;
use Relaticle\Sequences\Models\MailboxRequest;

final readonly class MailboxRequestSource implements RequestSource
{
    public const string KIND = 'sequence_mailbox';

    public function __construct(private DecideMailboxRequest $decide) {}

    public function kind(): string
    {
        return self::KIND;
    }

    public function historyLinks(Workspace $workspace): array
    {
        return [];
    }

    /** @return Collection<int, InboxRequest> */
    public function pendingFor(User $user, Workspace $workspace): Collection
    {
        return $this->pending($user, $workspace)->toBase()->map($this->present(...))->values();
    }

    public function find(User $user, Workspace $workspace, string $requestId): ?InboxRequest
    {
        $request = $this->pending($user, $workspace)->find($requestId);

        return $request instanceof MailboxRequest ? $this->present($request) : null;
    }

    public function countPendingFor(User $user, Workspace $workspace): int
    {
        return $this->pending($user, $workspace)->count();
    }

    public function approve(User $user, Workspace $workspace, string $requestId): bool
    {
        return $this->decide->execute($user, $this->owned($user, $workspace, $requestId), MailboxRequest::ALLOWED);
    }

    public function deny(User $user, Workspace $workspace, string $requestId): bool
    {
        return $this->decide->execute($user, $this->owned($user, $workspace, $requestId), MailboxRequest::DENIED);
    }

    private function owned(User $user, Workspace $workspace, string $requestId): MailboxRequest
    {
        return $this->askedOf($user, $workspace)->findOrFail($requestId);
    }

    /** @return Builder<MailboxRequest> */
    private function askedOf(User $user, Workspace $workspace): Builder
    {
        return MailboxRequest::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspace->id)->where('owner_id', $user->id);
    }

    // The policy refuses a workspace whose plan has no sequences.
    /** @return EloquentCollection<int, MailboxRequest> */
    private function pending(User $user, Workspace $workspace): EloquentCollection
    {
        if (! EmailIntegrationServiceProvider::enabled()) {
            return new EloquentCollection;
        }

        return $this->askedOf($user, $workspace)->where('status', MailboxRequest::PENDING)->whereHas('mailbox')
            ->whereHas('requester', static fn (Builder $requester): Builder => $requester->whereIn('id', User::query()->memberOf($workspace)->select('id')))
            ->with(['requester', 'sequence', 'mailbox'])->latest()->get()
            ->filter(static fn (MailboxRequest $request): bool => $request->sequence !== null && $user->can('view', $request->sequence));
    }

    private function present(MailboxRequest $request): InboxRequest
    {
        $address = $request->mailbox?->email_address;
        $connected = $request->mailbox?->status !== EmailAccountStatus::DISCONNECTED;

        return new InboxRequest(
            id: $request->id,
            kind: self::KIND,
            title: __('sequences::mail.mailbox.request.title', ['name' => $request->requester?->name]),
            body: $request->sequence?->name,
            requester: $request->requester,
            createdAt: $request->created_at,
            expiresAt: null,
            detail: __('sequences::mail.mailbox.request.'.($connected ? 'detail' : 'disconnected'), ['address' => $address]),
            primaryLabel: $connected ? $this->allowLabel() : null,
            approvedLabel: __('sequences::mail.mailbox.request.allowed'),
            reviewEvent: null,
        );
    }

    private function allowLabel(): string
    {
        return __('sequences::mail.mailbox.request.allow');
    }
}

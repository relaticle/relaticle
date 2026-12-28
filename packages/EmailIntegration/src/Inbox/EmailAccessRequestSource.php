<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Inbox;

use App\Contracts\Inbox\RequestSource;
use App\Data\InboxRequest;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Relaticle\EmailIntegration\Actions\ApproveEmailAccessRequestAction;
use Relaticle\EmailIntegration\Actions\DenyEmailAccessRequestAction;
use Relaticle\EmailIntegration\EmailIntegrationServiceProvider;
use Relaticle\EmailIntegration\Enums\AccessApprovalOutcome;
use Relaticle\EmailIntegration\Filament\Pages\EmailAccessRequestsPage;
use Relaticle\EmailIntegration\Livewire\EmailAccessNotificationHandler;
use Relaticle\EmailIntegration\Models\EmailAccessRequest;

final readonly class EmailAccessRequestSource implements RequestSource
{
    public const string KIND = 'email_access';

    public function __construct(
        private ApproveEmailAccessRequestAction $approve,
        private DenyEmailAccessRequestAction $deny,
    ) {}

    public function kind(): string
    {
        return self::KIND;
    }

    public function historyLinks(Workspace $workspace): array
    {
        return EmailIntegrationServiceProvider::enabled()
            ? [EmailAccessRequestsPage::sentUrl($workspace) => __('filament/notifications/email-access-requested.sent')]
            : [];
    }

    /** @return Collection<int, InboxRequest> */
    public function pendingFor(User $user, Workspace $workspace): Collection
    {
        if (! EmailIntegrationServiceProvider::enabled()) {
            return new Collection;
        }

        return $this->pending($user, $workspace)
            ->with(['requester', 'email.participants'])
            ->latest()
            ->get()
            ->map(fn (EmailAccessRequest $request): InboxRequest => $this->present($request, $user));
    }

    public function find(User $user, Workspace $workspace, string $requestId): ?InboxRequest
    {
        if (! EmailIntegrationServiceProvider::enabled()) {
            return null;
        }

        $request = $this->pending($user, $workspace)
            ->with(['requester', 'email.participants'])
            ->whereKey($requestId)
            ->first();

        return $request instanceof EmailAccessRequest ? $this->present($request, $user) : null;
    }

    public function countPendingFor(User $user, Workspace $workspace): int
    {
        if (! EmailIntegrationServiceProvider::enabled()) {
            return 0;
        }

        return EmailAccessRequest::countPendingIncomingFor($user, $workspace);
    }

    public function approve(User $user, Workspace $workspace, string $requestId): bool
    {
        $request = $this->findOwned($user, $workspace, $requestId);
        if (! $request->isOpen() || $request->email === null) {
            return false;
        }

        abort_if($request->requiresReview(), 403);

        return $this->approve->execute($request, $user) === AccessApprovalOutcome::Approved;
    }

    public function deny(User $user, Workspace $workspace, string $requestId): bool
    {
        return $this->deny->execute($this->findOwned($user, $workspace, $requestId), $user);
    }

    /** @return Builder<EmailAccessRequest> */
    private function owned(User $user, Workspace $workspace): Builder
    {
        return EmailAccessRequest::query()
            ->where('owner_id', $user->getKey())
            ->where('workspace_id', $workspace->getKey());
    }

    /** @return Builder<EmailAccessRequest> */
    private function pending(User $user, Workspace $workspace): Builder
    {
        return EmailAccessRequest::query()->pendingIncomingFor($user, $workspace);
    }

    private function findOwned(User $user, Workspace $workspace, string $requestId): EmailAccessRequest
    {
        abort_unless(EmailIntegrationServiceProvider::enabled(), 404);

        return $this->owned($user, $workspace)->whereKey($requestId)->firstOrFail();
    }

    private function present(EmailAccessRequest $request, User $owner): InboxRequest
    {
        $email = $request->email;
        $requester = $request->requester;
        $available = $email !== null && $owner->can('viewBody', $email);
        $blocked = $available && $email->isSharingBlocked();

        return new InboxRequest(
            id: (string) $request->getKey(),
            kind: self::KIND,
            title: $requester === null
                ? __('filament/notifications/email-access-requested.title_without_requester')
                : __('filament/notifications/email-access-requested.requested_by_'.$request->tier_requested, ['name' => $requester->name]),
            body: $available ? $email->displaySubject() : __('filament/notifications/email-access-responded.unavailable'),
            requester: $requester,
            createdAt: CarbonImmutable::instance($request->created_at),
            expiresAt: $request->deadline(),
            detail: $available ? collect([
                $request->accessLabel(),
                $email->accessContext($owner),
                $blocked ? __('filament/pages/record-emails.notifications.sharing_unavailable.title') : null,
            ])->filter()->implode("\n") : '',
            primaryLabel: $available && $requester !== null && ! $blocked ? $request->approvalLabel() : null,
            approvedLabel: __('notifications.panel.requests.approved'),
            reviewEvent: $request->requiresReview() ? EmailAccessNotificationHandler::REVIEW_EVENT : null,
        );
    }
}

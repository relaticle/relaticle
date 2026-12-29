<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Data\InboxRequest;
use App\Enums\Notifications\RequestOutcome;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Inbox\InboxRequests;

final readonly class DecideInboxRequest
{
    public function __construct(private InboxRequests $requests) {}

    /**
     * @return array{InboxRequest, RequestOutcome}|null
     */
    public function execute(User $user, Workspace $workspace, string $kind, string $id, RequestOutcome $wanted): ?array
    {
        $request = $this->requests->find($user, $workspace, $kind, $id);

        $isDecided = $wanted === RequestOutcome::Approved
            ? $this->requests->approve($user, $workspace, $kind, $id)
            : $this->requests->deny($user, $workspace, $kind, $id);

        if (! $request instanceof InboxRequest || (! $isDecided && $this->requests->find($user, $workspace, $kind, $id) instanceof InboxRequest)) {
            return null;
        }

        return [$request, $isDecided ? $wanted : RequestOutcome::AlreadyDecided];
    }
}

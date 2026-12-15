<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Relaticle\EmailIntegration\Enums\AccessApprovalOutcome;
use Relaticle\EmailIntegration\Enums\EmailAccessRequestStatus;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Models\EmailAccessRequest;
use Relaticle\EmailIntegration\Notifications\EmailAccessRespondedNotification;
use Relaticle\EmailIntegration\Services\EmailSharingService;
use Relaticle\EmailIntegration\Services\EmailVisibilityService;
use Relaticle\EmailIntegration\Services\PrivacyService;

final readonly class ApproveEmailAccessRequestAction
{
    public function __construct(
        private DecideEmailAccessRequest $decide,
        private EmailSharingService $sharingService,
        private EmailVisibilityService $visibility,
        private PrivacyService $privacy,
    ) {}

    public function execute(EmailAccessRequest $accessRequest, User $actor): AccessApprovalOutcome
    {
        abort_unless($accessRequest->owner_id === $actor->getKey(), 403);

        if (! $accessRequest->isOpen()) {
            return AccessApprovalOutcome::NoLongerPending;
        }

        $owner = $accessRequest->owner;
        $requester = $accessRequest->requester;

        if ($owner === null || $requester === null) {
            return AccessApprovalOutcome::NoLongerPending;
        }

        $outcome = DB::transaction(function () use ($accessRequest, $actor, $owner, $requester): AccessApprovalOutcome {
            $email = $accessRequest->email()->lockForUpdate()->first();

            if ($email === null) {
                return AccessApprovalOutcome::NoLongerPending;
            }

            abort_unless($requester->belongsToWorkspaceId($email->workspace_id), 403);

            if ($this->visibility->isHiddenFromTeammate($email)) {
                return AccessApprovalOutcome::SharingBlocked;
            }

            if (! $this->decide->execute($accessRequest, EmailAccessRequestStatus::APPROVED, $actor)) {
                return AccessApprovalOutcome::NoLongerPending;
            }

            $current = $this->privacy->effectiveTier($email, $requester);
            $requested = EmailPrivacyTier::from($accessRequest->tier_requested);

            $granted = $current instanceof EmailPrivacyTier && $current->openness() > $requested->openness() ? $current : $requested;

            $this->sharingService->shareEmail($email, $owner, $requester, $granted);

            return AccessApprovalOutcome::Approved;
        });

        if ($outcome === AccessApprovalOutcome::Approved) {
            $requester->notify(new EmailAccessRespondedNotification($accessRequest));
        }

        return $outcome;
    }
}

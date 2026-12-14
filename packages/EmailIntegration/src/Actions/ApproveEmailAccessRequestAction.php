<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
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

    public function execute(EmailAccessRequest $accessRequest, User $actor): bool
    {
        abort_unless($accessRequest->owner_id === $actor->getKey(), 403);

        if (! $accessRequest->isOpen()) {
            return false;
        }

        $owner = $accessRequest->owner;
        $requester = $accessRequest->requester;

        if ($owner === null || $requester === null) {
            return false;
        }

        $approved = DB::transaction(function () use ($accessRequest, $actor, $owner, $requester): bool {
            $email = $accessRequest->email()->lockForUpdate()->first();

            if ($email === null) {
                return false;
            }

            abort_unless($requester->belongsToWorkspaceId($email->workspace_id), 403);

            if ($this->visibility->isHiddenFromTeammate($email)) {
                return false;
            }

            if (! $this->decide->execute($accessRequest, EmailAccessRequestStatus::APPROVED, $actor)) {
                return false;
            }

            $current = $this->privacy->effectiveTier($email, $requester);
            $requested = EmailPrivacyTier::from($accessRequest->tier_requested);

            if (! $current instanceof EmailPrivacyTier || $current->openness() < $requested->openness()) {
                $this->sharingService->shareEmail($email, $owner, $requester, $requested);
            }

            return true;
        });

        if (! $approved) {
            return false;
        }

        $requester->notify(new EmailAccessRespondedNotification($accessRequest));

        return true;
    }
}

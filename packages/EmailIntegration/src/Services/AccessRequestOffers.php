<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Services;

use App\Models\User;
use Relaticle\EmailIntegration\Enums\EmailAccessRequestStatus;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAccessRequest;

/**
 * What a member can do with an access request in the list of those they got or of those they sent.
 */
final readonly class AccessRequestOffers
{
    public function opens(User $viewer, EmailAccessRequest $request): bool
    {
        return $request->email instanceof Email && $viewer->can('viewBody', $request->email);
    }

    /** Full access is given only after a look at the email. */
    public function needsReview(EmailAccessRequest $request, bool $isSent): bool
    {
        return ! $isSent && $request->isOpen() && $request->requiresReview() && ! $this->isSharingBlocked($request);
    }

    public function shares(User $viewer, EmailAccessRequest $request, bool $isSent): bool
    {
        return ! $isSent && $request->isOpen() && ! $request->requiresReview() && ! $this->isSharingBlocked($request) && $this->opens($viewer, $request);
    }

    public function denies(EmailAccessRequest $request, bool $isSent): bool
    {
        return ! $isSent && $request->isOpen();
    }

    public function cancels(EmailAccessRequest $request, bool $isSent): bool
    {
        return $isSent && $request->isOpen();
    }

    public function asksAgain(User $viewer, EmailAccessRequest $request, bool $isSent): bool
    {
        return $isSent
            && $request->status === EmailAccessRequestStatus::EXPIRED
            && $request->email instanceof Email
            && $viewer->can('requestAccess', $request->email)
            && ! $request->email->getAttribute('viewer_has_pending_access_request');
    }

    public function warning(EmailAccessRequest $request, bool $isSent): ?string
    {
        if ($isSent || ! $request->isOpen() || ! $this->isSharingBlocked($request)) {
            return null;
        }

        return __('filament/pages/record-emails.notifications.sharing_unavailable.title');
    }

    private function isSharingBlocked(EmailAccessRequest $request): bool
    {
        $email = $request->email;

        return $email instanceof Email && once(static fn (): bool => $email->isSharingBlocked());
    }
}

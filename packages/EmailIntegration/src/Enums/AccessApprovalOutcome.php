<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Enums;

enum AccessApprovalOutcome
{
    case Approved;
    case NoLongerPending;
    case SharingBlocked;

    public function warning(): ?string
    {
        if ($this === self::Approved) {
            return null;
        }

        return match ($this) {
            self::NoLongerPending => __('filament/pages/email-access-requests.notifications.no_longer_pending'),
            self::SharingBlocked => __('filament/pages/record-emails.notifications.sharing_unavailable.title'),
        };
    }
}

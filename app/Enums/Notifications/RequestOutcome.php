<?php

declare(strict_types=1);

namespace App\Enums\Notifications;

use App\Data\InboxRequest;

enum RequestOutcome: string
{
    case Approved = 'approved';
    case Denied = 'denied';
    case AlreadyDecided = 'already_decided';

    public function label(InboxRequest $request): string
    {
        return match ($this) {
            self::Approved => $request->approvedLabel,
            self::Denied => __('notifications.panel.requests.denied'),
            self::AlreadyDecided => __('notifications.panel.requests.already_decided'),
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Approved => 'lucide-check',
            self::Denied => 'lucide-x',
            self::AlreadyDecided => 'lucide-info',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Approved => 'success',
            self::Denied, self::AlreadyDecided => 'gray',
        };
    }

    public function announcement(InboxRequest $request): string
    {
        return match ($this) {
            self::Approved => __('notifications.panel.announcements.approved', ['outcome' => $request->approvedLabel, 'title' => $request->title]),
            self::Denied => __('notifications.panel.announcements.denied', ['title' => $request->title]),
            self::AlreadyDecided => __('notifications.panel.announcements.already_decided', ['title' => $request->title]),
        };
    }
}

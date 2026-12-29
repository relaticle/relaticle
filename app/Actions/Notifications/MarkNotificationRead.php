<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Models\Notification;
use App\Models\User;

final readonly class MarkNotificationRead
{
    public function execute(User $user, Notification $row, bool $isRead = true): void
    {
        abort_unless(
            $row->getAttribute('notifiable_type') === $user->getMorphClass() && (string) $row->getAttribute('notifiable_id') === (string) $user->getKey(),
            403,
        );

        $isRead ? $row->markAsRead() : $row->markAsUnread();
    }
}

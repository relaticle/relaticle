<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Models\User;
use App\Models\Workspace;

final readonly class MarkAllNotificationsRead
{
    public function execute(User $user, Workspace $workspace): void
    {
        $user->notifications()->visibleIn($workspace)->whereNull('read_at')->update(['read_at' => now()]);
    }
}

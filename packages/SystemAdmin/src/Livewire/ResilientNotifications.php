<?php

declare(strict_types=1);

namespace Relaticle\SystemAdmin\Livewire;

use Filament\Livewire\Notifications;
use Relaticle\SystemAdmin\Filament\Notifications\NotificationCollection;

final class ResilientNotifications extends Notifications
{
    // Livewire hydrates with the class it dehydrated, so the first collection decides the rest.
    public function mount(): void
    {
        $this->notifications = new NotificationCollection;
        $this->pullNotificationsFromSession();
    }
}

<?php

declare(strict_types=1);

namespace App\Web\Account\ViewModels;

use App\Enums\Notifications\NotificationChannel;
use App\Enums\Notifications\NotificationType;
use App\Models\User;
use App\Models\Workspace;
use Inertia\ProvidesInertiaProperties;
use Inertia\RenderContext;

final readonly class UnsubscribeViewModel implements ProvidesInertiaProperties
{
    public function __construct(private User $user, private NotificationType $type) {}

    /**
     * @return array<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): array
    {
        $isSubscribed = $this->user->wantsNotification($this->type, NotificationChannel::Email);
        $state = $isSubscribed ? '' : 'done_';
        $workspace = $this->user->currentWorkspace ?? $this->user->allWorkspaces()->first();

        return [
            'action' => $isSubscribed ? $context->request->fullUrl() : null,
            'settings' => $workspace instanceof Workspace
                ? route('filament.app.settings.pages.notifications', ['tenant' => $workspace->slug])
                : url()->getAppUrl(),
            'strings' => [
                'title' => __('mail.unsubscribe.title'),
                'heading' => __("mail.unsubscribe.{$state}heading"),
                'text' => __("mail.unsubscribe.{$state}body", ['email' => $this->user->email]),
                'confirm' => __('mail.unsubscribe.confirm'),
                'settings' => __('mail.unsubscribe.settings'),
            ],
        ];
    }
}

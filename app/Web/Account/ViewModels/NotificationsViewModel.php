<?php

declare(strict_types=1);

namespace App\Web\Account\ViewModels;

use App\Enums\Notifications\NotificationChannel;
use App\Enums\Notifications\NotificationType;
use App\Models\User;
use App\Support\IconPath;
use App\Support\Words;
use App\Web\Settings\Presenters\SettingsMenu;
use Illuminate\Container\Attributes\CurrentUser;
use Inertia\ProvidesInertiaProperties;
use Inertia\RenderContext;

final readonly class NotificationsViewModel implements ProvidesInertiaProperties
{
    public function __construct(#[CurrentUser] private User $user, private SettingsMenu $menu) {}

    /**
     * @return array<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): array
    {
        return [
            'menu' => fn (): array => $this->menu->of($context->request),
            'digest' => ['type' => NotificationType::TaskDigest, 'channel' => NotificationChannel::Email, 'isOn' => $this->user->wantsNotification(NotificationType::TaskDigest, NotificationChannel::Email)],
            'channels' => array_map(static fn (NotificationChannel $channel): array => [
                'name' => $channel,
                'label' => $channel->label(),
                'icon' => IconPath::for($channel->icon()),
            ], NotificationChannel::cases()),
            'types' => array_map(fn (NotificationType $type): array => [
                'name' => $type,
                'label' => $type->label(),
                'description' => $type->description(),
                'isOn' => $this->choices($type),
            ], NotificationType::offered()),
            'strings' => Words::of('notifications'),
        ];
    }

    /**
     * @return array<string, bool>
     */
    private function choices(NotificationType $type): array
    {
        $choices = [];

        foreach ($type->channels() as $channel) {
            $choices[$channel->value] = $this->user->wantsNotification($type, $channel);
        }

        return $choices;
    }
}

<?php

declare(strict_types=1);

namespace App\Enums\Notifications;

use App\Features\EmailIntegration;
use Laravel\Pennant\Feature;

enum NotificationType: string
{
    case TaskAssigned = 'task_assigned';
    case EmailAccess = 'email_access';
    case EmailShared = 'email_shared';
    case TaskDigest = 'task_digest';

    public function group(): NotificationGroup
    {
        return match ($this) {
            self::TaskAssigned, self::EmailAccess, self::EmailShared => NotificationGroup::Collaboration,
            self::TaskDigest => NotificationGroup::Digest,
        };
    }

    public function label(): string
    {
        return __("notifications.types.{$this->value}.label");
    }

    public function description(): string
    {
        return __("notifications.types.{$this->value}.description");
    }

    /** @return array<int, NotificationChannel> */
    public function channels(): array
    {
        return match ($this) {
            self::TaskAssigned, self::EmailAccess, self::EmailShared => [NotificationChannel::InApp, NotificationChannel::Email],
            self::TaskDigest => [NotificationChannel::Email],
        };
    }

    public function defaultEnabled(NotificationChannel $channel): bool
    {
        return match ($this) {
            self::TaskAssigned => $channel === NotificationChannel::InApp,
            self::EmailAccess, self::EmailShared, self::TaskDigest => true,
        };
    }

    public function requiresEmailIntegration(): bool
    {
        return match ($this) {
            self::EmailAccess, self::EmailShared => true,
            self::TaskAssigned, self::TaskDigest => false,
        };
    }

    /** @return array<int, self> */
    public static function collaboration(): array
    {
        return array_values(array_filter(
            self::cases(),
            fn (self $type): bool => $type->group() === NotificationGroup::Collaboration,
        ));
    }

    /** @return list<self> what a member can choose about, without the emails while they are off */
    public static function offered(): array
    {
        $hasEmail = Feature::for(null)->active(EmailIntegration::class);

        return array_values(array_filter(
            self::collaboration(),
            fn (self $type): bool => $hasEmail || ! $type->requiresEmailIntegration(),
        ));
    }

    /** @return array<int, self> */
    public static function digests(): array
    {
        return array_values(array_filter(
            self::cases(),
            fn (self $type): bool => $type->group() === NotificationGroup::Digest,
        ));
    }
}

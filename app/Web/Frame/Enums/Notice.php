<?php

declare(strict_types=1);

namespace App\Web\Frame\Enums;

/**
 * What a person reads in place of the page they asked for.
 */
enum Notice: string
{
    case SignedOut = 'signed_out';
    case Forbidden = 'forbidden';
    case NotFound = 'not_found';
    case Gone = 'gone';
    case RecordGone = 'record_gone';
    case Expired = 'expired';
    case Throttled = 'throttled';

    /**
     * A 500 and a 503 have none. The page that says the app is broken must not need the app.
     */
    public static function forStatus(int $status): ?self
    {
        return match ($status) {
            401 => self::SignedOut,
            403 => self::Forbidden,
            404 => self::NotFound,
            410 => self::Gone,
            419 => self::Expired,
            429 => self::Throttled,
            default => null,
        };
    }

    public function heading(): string
    {
        return match ($this) {
            self::RecordGone => __('This record no longer exists'),
            self::Throttled => __('notifications.throttled.title'),
            default => __("errors.{$this->value}.heading"),
        };
    }

    public function text(int $seconds): string
    {
        return match ($this) {
            self::RecordGone => __('It was deleted after this conversation referenced it.'),
            self::Throttled => __('notifications.throttled.body', ['seconds' => $seconds]),
            default => __("errors.{$this->value}.text"),
        };
    }
}

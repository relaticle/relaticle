<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Support;

use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;

final readonly class SharingTierChangeConfirmation
{
    public static function phrase(): string
    {
        return __('email/privacy-settings.sharing_confirmation.phrase');
    }

    public static function requiresTypedConfirmation(EmailPrivacyTier $tier): bool
    {
        return $tier === EmailPrivacyTier::FULL;
    }

    public static function isConfirmedBy(EmailPrivacyTier $tier, string $typed): bool
    {
        return ! self::requiresTypedConfirmation($tier) || trim($typed) === self::phrase();
    }

    public static function modalHeading(): string
    {
        return __('email/privacy-settings.sharing_confirmation.heading');
    }

    public static function mailboxModalDescription(EmailPrivacyTier $newTier): string
    {
        return match ($newTier) {
            EmailPrivacyTier::FULL => __('email/privacy-settings.sharing_confirmation.mailbox_full_access_description'),
            default => __('email/privacy-settings.sharing_confirmation.mailbox_description', [
                'tier' => $newTier->getLabel(),
            ]),
        };
    }
}

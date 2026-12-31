<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Presenters;

use App\Support\IconPath;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;

/**
 * How much of an email others can see, one card for each level.
 */
final readonly class SharingLevels
{
    /**
     * @return list<array{value: EmailPrivacyTier, label: string, description: string, icon: string}>
     */
    public static function all(): array
    {
        return array_map(static fn (EmailPrivacyTier $tier): array => [
            'value' => $tier,
            'label' => $tier->getLabel(),
            'description' => $tier->getDescription(),
            'icon' => IconPath::for($tier->getIcon()),
        ], EmailPrivacyTier::cases());
    }
}

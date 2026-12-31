<?php

declare(strict_types=1);

namespace App\Web\Onboarding\Presenters;

use App\Enums\OnboardingReferralSource;
use App\Enums\OnboardingUseCase;
use App\Support\IconPath;

/**
 * The buttons a new workspace answers a question with, and the ones that ask further.
 */
final readonly class SetupChoices
{
    /**
     * @param  list<OnboardingReferralSource|OnboardingUseCase>  $choices
     * @return list<array{value: string, label: string, icon: string, isLogo: bool, details: list<array{value: string, label: string}>}>
     */
    public static function of(array $choices): array
    {
        return array_map(static fn (OnboardingReferralSource|OnboardingUseCase $choice): array => [
            'value' => $choice->value,
            'label' => $choice->getLabel(),
            'icon' => IconPath::for($choice->getIcon()),
            'isLogo' => str_starts_with($choice->getIcon(), 'ri-'),
            'details' => array_map(
                static fn (string $value, string $label): array => ['value' => $value, 'label' => $label],
                array_keys($choice->getSubOptions()),
                array_values($choice->getSubOptions()),
            ),
        ], $choices);
    }
}

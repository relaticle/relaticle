<?php

declare(strict_types=1);

namespace App\Domain\Billing\Data;

/**
 * The plans a member may choose from in the window that sells them.
 *
 * @phpstan-type Price array{rate: string, amount: string}
 * @phpstan-type PlanChoice array{name: string, label: string, tagline: string, save: string, lineItem: string, credits: string, yearly: Price, monthly: Price}
 */
final readonly class UpgradeOffer
{
    /**
     * @param  string  $url  takes the choice and answers with the payment page
     * @param  non-empty-list<PlanChoice>  $plans
     * @param  array<string, mixed>  $words
     */
    public function __construct(
        public string $url,
        public ?string $trialNotice,
        public array $plans,
        public array $words,
    ) {}
}

<?php

declare(strict_types=1);

namespace App\Domain\Billing\Data;

final readonly class BillingNotice
{
    /**
     * @param  bool  $opensPlans  the plans open over the page, so the page need not change
     */
    public function __construct(
        public string $label,
        public string $action,
        public bool $isUrgent,
        public ?string $url,
        public bool $opensPlans,
    ) {}
}

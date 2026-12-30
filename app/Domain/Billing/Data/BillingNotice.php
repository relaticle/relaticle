<?php

declare(strict_types=1);

namespace App\Domain\Billing\Data;

final readonly class BillingNotice
{
    /**
     * @param  ?string  $modal  the window that takes the offer, when the page need not change
     */
    public function __construct(
        public string $label,
        public string $action,
        public bool $isUrgent,
        public ?string $url,
        public ?string $modal,
    ) {}
}

<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;
use Illuminate\Support\Arr;
use Laravel\Cashier\Subscription;

enum Plan: string implements HasColor, HasLabel
{
    case Baseline = 'baseline';
    case Pro = 'pro';
    case Scale = 'scale';
    case Enterprise = 'enterprise';

    public static function default(): self
    {
        return self::Baseline;
    }

    /**
     * Resolve the plan a Stripe price id belongs to, using the price map in
     * `config('services.stripe.prices')` where each key is `<plan>_<interval>`.
     */
    public static function fromStripePrice(?string $priceId): ?self
    {
        $key = self::stripePriceKey($priceId);

        return $key === null ? null : self::tryFrom(explode('_', $key)[0]);
    }

    public static function fromStripeProduct(?string $productId): ?self
    {
        if ($productId === null) {
            return null;
        }

        return Arr::first(self::cases(), fn (self $plan): bool => $plan->stripeProduct() === $productId);
    }

    public static function soldBy(Subscription $subscription): ?self
    {
        return Arr::first(self::cases(), fn (self $plan): bool => $plan->stripeProduct() !== null && $subscription->hasProduct($plan->stripeProduct()));
    }

    /**
     * The human label for a Stripe price id, `Pro · monthly`. Falls back to the
     * id itself when it is not in the price map, so an unmapped price is still
     * identifiable on screen.
     */
    public static function stripePriceLabel(?string $priceId): string
    {
        $plan = self::fromStripePrice($priceId);

        if (! $plan instanceof self) {
            return $priceId ?? '—';
        }

        $interval = self::intervalFromStripePrice($priceId);

        return $interval === null ? $plan->getLabel() : "{$plan->getLabel()} · {$interval}";
    }

    /**
     * The billing interval a Stripe price id sells the plan at (`monthly`,
     * `yearly`), read from the same map. Null when the id is not in it.
     */
    public static function intervalFromStripePrice(?string $priceId): ?string
    {
        $key = self::stripePriceKey($priceId);

        return $key === null ? null : explode('_', $key, 2)[1] ?? null;
    }

    /**
     * The `<plan>_<interval>` key a Stripe price id sits under in
     * `config('services.stripe.prices')`.
     *
     * The single place the map is walked: a display helper that re-listed
     * `pro_monthly` and `pro_yearly` by hand went stale the moment a price was
     * added, and showed the raw `price_...` id instead.
     */
    private static function stripePriceKey(?string $priceId): ?string
    {
        if ($priceId === null) {
            return null;
        }

        /** @var array<string, string|null> $prices */
        $prices = config('services.stripe.prices', []);

        foreach ($prices as $key => $mappedPriceId) {
            if ($mappedPriceId !== null && $mappedPriceId === $priceId) {
                return $key;
            }
        }

        return null;
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Baseline => __('enums/plan.baseline'),
            self::Pro => __('enums/plan.pro'),
            self::Scale => __('enums/plan.scale'),
            self::Enterprise => __('enums/plan.enterprise'),
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Baseline => 'gray',
            self::Pro => 'success',
            self::Scale => 'info',
            self::Enterprise => 'primary',
        };
    }

    public function marketingLabel(): string
    {
        return match ($this) {
            self::Baseline => $this->getLabel(),
            self::Pro => __('billing.plans.cloud_pro'),
            self::Scale => __('billing.plans.cloud_scale'),
            self::Enterprise => __('billing.plans.enterprise'),
        };
    }

    public function credits(): int
    {
        return match ($this) {
            self::Baseline => 300,
            self::Pro => 2_000,
            self::Scale => 5_000,
            self::Enterprise => 10_000,
        };
    }

    public function typicalReplies(): int
    {
        // Production average of 2,050 chat charges across 498 workspaces, 2026-09-21 to 2026-11-20.
        $creditsPerTypicalReply = 1.66;

        return intdiv((int) floor($this->credits() / $creditsPerTypicalReply), 100) * 100;
    }

    public static function trialCredits(): int
    {
        return 300;
    }

    public function rateLimit(): int
    {
        return match ($this) {
            self::Baseline => 10,
            self::Pro => 30,
            self::Scale => 60,
            self::Enterprise => 60,
        };
    }

    /**
     * How many mailboxes a workspace on this plan may connect. Null is unlimited.
     * Checked when a mailbox is connected, never when a plan changes, so a
     * downgrade disconnects nothing.
     */
    public function connectedMailboxes(): ?int
    {
        return match ($this) {
            self::Baseline => 1,
            self::Pro => 10,
            self::Scale => 50,
            self::Enterprise => null,
        };
    }

    public static function trialConnectedMailboxes(): int
    {
        return 1;
    }

    public function throughputMultiplier(): int
    {
        return match ($this) {
            self::Baseline, self::Pro => 1,
            self::Scale => 3,
            self::Enterprise => 10,
        };
    }

    /** @return array{workspace: int, read: int, write: int} */
    public function apiLimits(): array
    {
        $throughput = $this->throughputMultiplier();

        return [
            'workspace' => 600 * $throughput,
            'read' => 300 * $throughput,
            'write' => 60 * $throughput,
        ];
    }

    public function mcpLimit(): int
    {
        return 120 * $this->throughputMultiplier();
    }

    public function isSelfServe(): bool
    {
        return match ($this) {
            self::Baseline, self::Enterprise => false,
            self::Pro, self::Scale => true,
        };
    }

    public function rank(): int
    {
        return match ($this) {
            self::Baseline => 0,
            self::Pro => 1,
            self::Scale => 2,
            self::Enterprise => 3,
        };
    }

    // Granted by hand and invoiced outside Stripe, so no Stripe subscription may replace it.
    public function isManaged(): bool
    {
        return match ($this) {
            self::Baseline, self::Pro, self::Scale => false,
            self::Enterprise => true,
        };
    }

    public function stripeProduct(): ?string
    {
        return match ($this) {
            self::Baseline, self::Pro, self::Scale => null,
            self::Enterprise => config('services.stripe.products.enterprise'),
        };
    }

    public function defaultYearlyPrice(): ?int
    {
        return match ($this) {
            self::Baseline, self::Pro, self::Scale => null,
            self::Enterprise => config()->integer('relaticle.enterprise.starting_price_yearly'),
        };
    }

    /**
     * The per-month price of a self-serve plan billed monthly.
     */
    public function monthlyPrice(): ?int
    {
        return match ($this) {
            self::Baseline, self::Enterprise => null,
            self::Pro => config()->integer('relaticle.pro.price_monthly'),
            self::Scale => config()->integer('relaticle.scale.price_monthly'),
        };
    }

    /**
     * The per-year price of a self-serve plan billed yearly.
     */
    public function yearlyPrice(): ?int
    {
        return match ($this) {
            self::Baseline, self::Enterprise => null,
            self::Pro => config()->integer('relaticle.pro.price_yearly'),
            self::Scale => config()->integer('relaticle.scale.price_yearly'),
        };
    }

    public function yearlyPricePerMonth(): ?int
    {
        $yearly = $this->yearlyPrice();

        return $yearly === null ? null : intdiv($yearly, 12);
    }

    public function yearlySavingPercent(): ?int
    {
        $monthly = $this->monthlyPrice();
        $yearly = $this->yearlyPrice();

        if ($monthly === null || $yearly === null) {
            return null;
        }

        return (int) round((1 - $yearly / ($monthly * 12)) * 100);
    }
}

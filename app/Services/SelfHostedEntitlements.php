<?php

declare(strict_types=1);

namespace App\Services;

use App\Contracts\Entitlements;
use App\Enums\Plan;
use App\Models\Workspace;

final readonly class SelfHostedEntitlements implements Entitlements
{
    public function metersCredits(Workspace $workspace): bool
    {
        return false;
    }

    public function creditAllowance(Workspace $workspace): int
    {
        return 0;
    }

    public function hasPremiumAi(Workspace $workspace): bool
    {
        return true;
    }

    public function modelPlan(?Workspace $workspace): ?Plan
    {
        return null;
    }

    public function chatRateLimit(Workspace $workspace): int
    {
        return (int) config('chat.rate_limit_per_minute');
    }

    public function allowsAccess(Workspace $workspace): bool
    {
        return true;
    }

    public function mailboxLimit(Workspace $workspace): ?int
    {
        return null;
    }

    public function enrichmentAllowance(Workspace $workspace): int
    {
        if (blank(config('enrichment.treg.token'))) {
            return 0;
        }

        return max(0, (int) config('enrichment.allowance'));
    }

    public function allowsAutofill(Workspace $workspace): bool
    {
        return true;
    }

    public function allowsSequences(Workspace $workspace): bool
    {
        return true;
    }
}

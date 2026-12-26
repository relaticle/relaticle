<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Enums\Plan;
use App\Models\Workspace;

interface Entitlements
{
    public function metersCredits(Workspace $workspace): bool;

    public function creditAllowance(Workspace $workspace): int;

    public function hasPremiumAi(Workspace $workspace): bool;

    // Null means no model is gated.
    public function modelPlan(?Workspace $workspace): ?Plan;

    public function chatRateLimit(Workspace $workspace): int;

    public function allowsAccess(Workspace $workspace): bool;

    public function mailboxLimit(Workspace $workspace): ?int;

    public function enrichmentAllowance(Workspace $workspace): int;

    public function allowsAutofill(Workspace $workspace): bool;

    public function allowsSequences(Workspace $workspace): bool;
}

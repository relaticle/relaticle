<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Admin\Enums;

use App\Enums\BillingStatus;
use App\Models\User;
use App\Models\Workspace;

enum UserPlan: string
{
    case Trial = 'trial';
    case TrialEnded = 'trial_ended';
    case Free = 'free';
    case Paid = 'paid';

    public static function of(User $user): self
    {
        if ((bool) $user->getAttribute('pays')) {
            return self::Paid;
        }

        $workspace = $user->currentWorkspace ?? $user->ownedWorkspaces()->with('subscriptions')->oldest()->first();

        if (! $workspace instanceof Workspace) {
            return self::Free;
        }

        // A subscription Stripe still holds in its trial reads as Subscribed, but nothing was paid yet.
        return match ($workspace->billingStatus()) {
            BillingStatus::Trialing, BillingStatus::Subscribed => self::Trial,
            BillingStatus::TrialEnded => self::TrialEnded,
            BillingStatus::PastDue, BillingStatus::Enterprise => self::Paid,
            BillingStatus::Grandfathered, BillingStatus::SubscriptionEnded, BillingStatus::Granted, BillingStatus::Free => self::Free,
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Trial => 'Trial',
            self::TrialEnded => 'Trial ended',
            self::Free => 'Free',
            self::Paid => 'Paid',
        };
    }
}

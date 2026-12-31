<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Billing\Http\Support;

use App\Enums\Plan;
use App\Models\Workspace;
use Illuminate\Http\Request;
use Relaticle\Cloud\Billing\Filament\Billing;

/**
 * Stripe sends the member back before it tells us about the payment.
 */
final readonly class CheckoutReturn
{
    public static function isActivating(Request $request, Workspace $workspace): bool
    {
        $plan = $workspace->currentPlan();

        return in_array($request->query('checkout'), [Billing::CHECKOUT_SUCCESS, Billing::CHECKOUT_REOPENED], true)
            && ! $workspace->subscribed()
            && ! ($plan instanceof Plan && $plan->isManaged());
    }
}

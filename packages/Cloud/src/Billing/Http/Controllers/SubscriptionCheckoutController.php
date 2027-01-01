<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Billing\Http\Controllers;

use App\Enums\Plan;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Relaticle\Cloud\Billing\Actions\CreateSubscriptionCheckout;
use Relaticle\Cloud\Billing\Http\Support\PaymentPage;
use Relaticle\Cloud\Billing\UpgradeOffers;

final readonly class SubscriptionCheckoutController
{
    public function store(Request $request, #[CurrentUser] User $user, CurrentWorkspace $current, UpgradeOffers $offers, CreateSubscriptionCheckout $checkout): JsonResponse
    {
        $workspace = $current->get();
        abort_unless($workspace instanceof Workspace && $offers->isOpenTo($user, $workspace), 403);

        $plan = Plan::tryFrom($request->string('plan')->toString());
        $interval = $request->string('interval')->toString();

        if (! $plan?->isSelfServe() || ! in_array($interval, CreateSubscriptionCheckout::INTERVALS, true)) {
            return PaymentPage::refuse();
        }

        return PaymentPage::open(fn (): string => $checkout->execute($workspace, $plan, $interval));
    }
}

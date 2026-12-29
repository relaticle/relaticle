<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Billing\Http\Controllers;

use App\Data\Notice;
use App\Enums\Plan;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Relaticle\Cloud\Billing\Actions\CreateSubscriptionCheckout;
use Relaticle\Cloud\Billing\UpgradeOffers;
use Throwable;

final readonly class SubscriptionCheckoutController
{
    public function store(Request $request, #[CurrentUser] User $user, CurrentWorkspace $current, UpgradeOffers $offers, CreateSubscriptionCheckout $checkout): JsonResponse
    {
        $workspace = $current->get();
        abort_unless($workspace instanceof Workspace && $offers->isOpenTo($user, $workspace), 403);

        try {
            return response()->json(['url' => $checkout->execute($workspace, Plan::from($request->string('plan')->toString()), $request->string('interval')->toString())]);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['notice' => new Notice('danger', __('cloud::billing.errors.checkout_failed'))]);
        }
    }
}

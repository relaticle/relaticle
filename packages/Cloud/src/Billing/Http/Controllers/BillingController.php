<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Billing\Http\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Features\Billing as BillingFeature;
use App\Models\Workspace;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as Page;
use Inertia\Support\Header;
use Laravel\Pennant\Feature;
use Relaticle\Cloud\Billing\Actions\CreateSubscriptionCheckout;
use Relaticle\Cloud\Billing\Http\ViewModels\BillingViewModel;
use Symfony\Component\HttpFoundation\Response;

final readonly class BillingController
{
    public function index(Request $request, #[ActiveWorkspace] Workspace $workspace): Page|Response
    {
        abort_unless(Feature::active(BillingFeature::class), 403);

        // The payment has opened the workspace again, and the page that waited for it has another document.
        if ($request->query('checkout') === CreateSubscriptionCheckout::CHECKOUT_REOPENED || $request->header(Header::PARTIAL_COMPONENT) === PausedBillingController::PAGE) {
            return Inertia::location(route('app.home', $workspace));
        }

        return Inertia::render('Billing/Index', resolve(BillingViewModel::class));
    }
}

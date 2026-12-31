<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Billing\Http\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Features\Billing as BillingFeature;
use App\Models\Workspace;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as Page;
use Inertia\Support\Header;
use Laravel\Pennant\Feature;
use Relaticle\Cloud\Billing\Filament\Billing;
use Relaticle\Cloud\Billing\Http\ViewModels\BillingViewModel;
use Symfony\Component\HttpFoundation\Response;

final readonly class BillingController
{
    public function index(Request $request, #[ActiveWorkspace] Workspace $workspace): Page|Response
    {
        abort_unless(Feature::active(BillingFeature::class), 403);

        // The payment has opened the workspace again, and the page that waited for it has another document.
        if ($request->query('checkout') === Billing::CHECKOUT_REOPENED || $request->header(Header::PARTIAL_COMPONENT) === PausedBillingController::PAGE) {
            return Inertia::location((string) Filament::getUrl($workspace));
        }

        return Inertia::render('Billing/Index', resolve(BillingViewModel::class));
    }
}

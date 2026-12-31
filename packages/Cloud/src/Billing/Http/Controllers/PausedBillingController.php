<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Billing\Http\Controllers;

use App\Web\Frame\Support\StandalonePage;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as Page;
use Inertia\Support\Header;
use Relaticle\Cloud\Billing\Http\ViewModels\PausedBillingViewModel;
use Symfony\Component\HttpFoundation\Response;

final readonly class PausedBillingController implements StandalonePage
{
    public const string PAGE = 'Standalone/PausedBilling';

    public function index(Request $request): Page|Response
    {
        // A link inside the app leads to another document, so it loads that one.
        if ($request->inertia() && $request->header(Header::PARTIAL_COMPONENT) !== self::PAGE) {
            return Inertia::location($request->fullUrl());
        }

        return Inertia::render(self::PAGE, resolve(PausedBillingViewModel::class));
    }
}

<?php

declare(strict_types=1);

namespace App\Web\Auth\Controllers;

use App\Domain\Auth\Data\ConnectorConsent;
use App\Web\Auth\ViewModels\ConnectorConsentViewModel;
use App\Web\Frame\Support\StandalonePage;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Laravel\Passport\Client;
use Symfony\Component\HttpFoundation\Response;

/**
 * Where a person lets Claude, ChatGPT, Cursor or another app into a workspace. Passport checks the request first, so the
 * provider that draws its screen calls this, and no route does.
 */
final readonly class ConnectorConsentController implements StandalonePage
{
    public function show(Request $request, ConnectorConsent $consent, Client $client, string $authToken, ?string $redirectHost): Response
    {
        $page = Inertia::render('Steps/ConnectorConsent', new ConnectorConsentViewModel($consent, $client, $authToken, $redirectHost))->toResponse($request);

        // Its token counts once, so a browser that goes Back has to ask for a new page.
        $page->headers->set('Cache-Control', 'no-store, private');

        return $page;
    }
}

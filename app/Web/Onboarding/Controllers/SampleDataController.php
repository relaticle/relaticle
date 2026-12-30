<?php

declare(strict_types=1);

namespace App\Web\Onboarding\Controllers;

use App\Actions\Onboarding\RemoveSampleData;
use App\Filament\Pages\Dashboard;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Auth\LoginDestination;
use App\Support\CurrentWorkspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

final readonly class SampleDataController
{
    public function destroy(Request $request, #[CurrentUser] User $user, CurrentWorkspace $current, RemoveSampleData $remove, LoginDestination $destination): Response
    {
        $workspace = $current->get();
        abort_unless($workspace instanceof Workspace, 404);

        $remove->execute($user, $workspace);

        $page = $request->headers->get('Referer');

        return $page !== null && $destination->isAccessible($user, $page) ? redirect()->to($page) : Inertia::location(Dashboard::getUrl());
    }
}

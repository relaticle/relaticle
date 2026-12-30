<?php

declare(strict_types=1);

namespace App\Web\Onboarding\Controllers;

use App\Actions\Onboarding\RemoveSampleData;
use App\Attributes\ActiveWorkspace;
use App\Filament\Pages\Dashboard;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Auth\LoginDestination;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

final readonly class SampleDataController
{
    public function destroy(Request $request, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, RemoveSampleData $remove, LoginDestination $destination): Response
    {
        $remove->execute($user, $workspace);

        $page = $request->headers->get('Referer');

        return $page !== null && $destination->isAccessible($user, $page) ? redirect()->to($page) : Inertia::location(Dashboard::getUrl());
    }
}

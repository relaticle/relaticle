<?php

declare(strict_types=1);

namespace App\Web\Auth\Controllers;

use App\Models\User;
use App\Support\Auth\AuthenticationSession;
use App\Web\Auth\ViewModels\IdentityViewModel;
use App\Web\Frame\Support\StandalonePage;
use App\Web\Frame\ViewModels\WaitingNoticesViewModel;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final readonly class IdentityController implements StandalonePage
{
    public function show(Request $request, #[CurrentUser] User $user, WaitingNoticesViewModel $notices): Response
    {
        AuthenticationSession::forgetExpiredOperation();

        // A provider that said no left its reason twice. The page shows it, so no toast repeats it here or later.
        if ($request->session()->has('error')) {
            $notices->pull();
        }

        return Inertia::render('Steps/ConfirmIdentity', new IdentityViewModel($user));
    }
}

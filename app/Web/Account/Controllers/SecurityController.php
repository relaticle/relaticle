<?php

declare(strict_types=1);

namespace App\Web\Account\Controllers;

use App\Web\Account\ViewModels\SecurityViewModel;
use Inertia\Inertia;
use Inertia\Response;

final readonly class SecurityController
{
    public function index(): Response
    {
        return Inertia::render('Account/Security', resolve(SecurityViewModel::class));
    }
}

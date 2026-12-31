<?php

declare(strict_types=1);

namespace App\Web\Account\Controllers;

use App\Web\Account\ViewModels\AppearanceViewModel;
use Inertia\Inertia;
use Inertia\Response;

final readonly class AppearanceController
{
    public function index(): Response
    {
        return Inertia::render('Account/Appearance', resolve(AppearanceViewModel::class));
    }
}

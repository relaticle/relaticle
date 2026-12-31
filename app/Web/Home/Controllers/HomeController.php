<?php

declare(strict_types=1);

namespace App\Web\Home\Controllers;

use App\Web\Home\ViewModels\HomeViewModel;
use Inertia\Inertia;
use Inertia\Response;

final readonly class HomeController
{
    public function index(): Response
    {
        return Inertia::render('Home/Index', resolve(HomeViewModel::class));
    }
}

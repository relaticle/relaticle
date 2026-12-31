<?php

declare(strict_types=1);

namespace App\Web\Settings\Controllers;

use App\Web\Settings\ViewModels\AllSettingsViewModel;
use Inertia\Inertia;
use Inertia\Response;

final readonly class AllSettingsController
{
    public function index(): Response
    {
        return Inertia::render('Settings/All', resolve(AllSettingsViewModel::class));
    }
}

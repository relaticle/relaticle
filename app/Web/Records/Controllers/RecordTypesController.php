<?php

declare(strict_types=1);

namespace App\Web\Records\Controllers;

use App\Web\Records\ViewModels\RecordTypesViewModel;
use Inertia\Inertia;
use Inertia\Response;

final readonly class RecordTypesController
{
    public function index(): Response
    {
        return Inertia::render('RecordTypes/Index', resolve(RecordTypesViewModel::class));
    }
}

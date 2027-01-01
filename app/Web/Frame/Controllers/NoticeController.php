<?php

declare(strict_types=1);

namespace App\Web\Frame\Controllers;

use App\Web\Frame\Enums\Notice;
use App\Web\Frame\Support\StandalonePage;
use App\Web\Frame\ViewModels\NoticeViewModel;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

final readonly class NoticeController implements StandalonePage
{
    public function show(Request $request, Notice $notice, int $status, int $seconds = 60): Response
    {
        return Inertia::render('Steps/Notice', new NoticeViewModel($notice, $seconds))
            ->toResponse($request)
            ->setStatusCode($status);
    }
}

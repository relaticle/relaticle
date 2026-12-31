<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Relaticle\EmailIntegration\Services\MeetingDayPresenter;

final readonly class MeetingDayController
{
    public function show(Request $request, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, MeetingDayPresenter $presenter): JsonResponse
    {
        $request->validate(['day' => ['nullable', 'date_format:Y-m-d']]);

        return response()->json($presenter->present($user, $workspace, $request->input('day')));
    }
}

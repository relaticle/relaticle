<?php

declare(strict_types=1);

namespace App\Web\Onboarding\Controllers;

use App\Models\User;
use App\Web\Onboarding\ViewModels\WorkspacePreviewViewModel;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class WorkspacePreviewController
{
    private const int LONGEST = 255;

    public function __invoke(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return response()->json(new WorkspacePreviewViewModel(
            $user,
            $request->string('name')->trim()->limit(self::LONGEST, '')->value(),
            $request->string('user_name')->trim()->limit(self::LONGEST, '')->value(),
        ));
    }
}

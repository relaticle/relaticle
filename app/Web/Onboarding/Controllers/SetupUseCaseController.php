<?php

declare(strict_types=1);

namespace App\Web\Onboarding\Controllers;

use App\Actions\Onboarding\SaveOnboardingUseCase;
use App\Attributes\ActiveWorkspace;
use App\Enums\WorkspaceSetupStep;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class SetupUseCaseController
{
    public function update(Request $request, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, SaveOnboardingUseCase $save): JsonResponse
    {
        $input = $request->only(['onboarding_use_case', 'onboarding_context', 'onboarding_other_use_case']);

        // Another tab may have answered. The page reads the step again either way.
        $save->execute($user, $workspace, $input, WorkspaceSetupStep::Invite);

        return response()->json();
    }
}

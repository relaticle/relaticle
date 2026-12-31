<?php

declare(strict_types=1);

namespace App\Web\Onboarding\Controllers;

use App\Actions\Onboarding\SaveOnboardingSharing;
use App\Attributes\ActiveWorkspace;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;

final readonly class SetupSharingController
{
    public function update(Request $request, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, SaveOnboardingSharing $save): JsonResponse
    {
        ['tier' => $tier] = $request->validate(['tier' => ['required', Rule::enum(EmailPrivacyTier::class)->only(SaveOnboardingSharing::OFFERED_TIERS)]]);

        $save->execute($user, $workspace, EmailPrivacyTier::from($tier));

        return response()->json();
    }
}

<?php

declare(strict_types=1);

namespace App\Web\Onboarding\Controllers;

use App\Actions\Onboarding\DismissActivationChecklist;
use App\Attributes\ActiveWorkspace;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;

final readonly class GuideController
{
    public function destroy(#[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, DismissActivationChecklist $dismiss): RedirectResponse
    {
        $dismiss->execute($user, $workspace);

        return back();
    }
}

<?php

declare(strict_types=1);

namespace App\Web\Onboarding\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Domain\Onboarding\Actions\SettleMailboxStep;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Frame\Support\StandalonePage;
use App\Web\Onboarding\ViewModels\WorkspaceSetupViewModel;
use Filament\Facades\Filament;
use Illuminate\Container\Attributes\CurrentUser;
use Inertia\Inertia;
use Inertia\Response as Page;
use Symfony\Component\HttpFoundation\Response;

final readonly class WorkspaceSetupController implements StandalonePage
{
    public function show(#[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, SettleMailboxStep $settle): Page|Response
    {
        // Home has another document, so a page that reads itself again leaves with a full load.
        if ($workspace->user_id !== $user->getKey() || $workspace->onboarding_step === null) {
            return Inertia::location((string) Filament::getUrl($workspace));
        }

        $settle->execute($user, $workspace);

        return Inertia::render('Onboarding/Setup', new WorkspaceSetupViewModel($user, $workspace));
    }
}

<?php

declare(strict_types=1);

namespace App\Web\Onboarding\Controllers;

use App\Actions\Onboarding\DismissActivationChecklist;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;

final readonly class GuideController
{
    public function destroy(#[CurrentUser] User $user, CurrentWorkspace $current, DismissActivationChecklist $dismiss): RedirectResponse
    {
        $workspace = $current->get();
        abort_unless($workspace instanceof Workspace, 404);

        $dismiss->execute($user, $workspace);

        return back();
    }
}

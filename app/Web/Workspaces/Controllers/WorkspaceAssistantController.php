<?php

declare(strict_types=1);

namespace App\Web\Workspaces\Controllers;

use App\Actions\Workspace\SetWorkspaceWebSearch;
use App\Attributes\ActiveWorkspace;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Relaticle\Chat\Enums\WebAccess;

final readonly class WorkspaceAssistantController
{
    public function update(Request $request, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, SetWorkspaceWebSearch $set): RedirectResponse
    {
        abort_unless(WebAccess::availableOnThisInstall(), 403);

        ['web_search' => $isOn] = $request->validate(['web_search' => ['required', 'boolean']]);
        $set->execute($user, $workspace, (bool) $isOn);

        Inertia::flash('toast', ['status' => 'success', 'title' => __('Saved')]);

        return back();
    }
}

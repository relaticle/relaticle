<?php

declare(strict_types=1);

namespace App\Web\Workspaces\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Domain\Workspaces\Actions\SetWorkspaceLogo;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

final readonly class WorkspaceLogoController
{
    // An empty logo takes the old one away. A missing one leaves it.
    public function update(Request $request, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, SetWorkspaceLogo $set): RedirectResponse
    {
        $request->validate(
            ['logo' => ['nullable', 'file', 'mimetypes:'.implode(',', Workspace::LOGO_MIME_TYPES), 'max:'.Workspace::LOGO_MAX_KILOBYTES]],
            attributes: ['logo' => mb_strtolower(__('workspaces.form.workspace_logo.label'))],
        );

        if ($request->has('logo')) {
            $set->execute($user, $workspace, $request->file('logo'));
        }

        Inertia::flash('toast', ['status' => 'success', 'title' => __('Saved')]);

        return back();
    }
}

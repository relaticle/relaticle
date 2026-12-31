<?php

declare(strict_types=1);

namespace App\Web\Workspaces\Controllers;

use App\Actions\Jetstream\UpdateWorkspaceName;
use App\Attributes\ActiveWorkspace;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Workspaces\ViewModels\WorkspaceViewModel;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

final readonly class WorkspaceController
{
    public function index(): Response
    {
        return Inertia::render('Workspace/General', resolve(WorkspaceViewModel::class));
    }

    // Without a slug the address follows the name.
    public function update(Request $request, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, UpdateWorkspaceName $update): HttpResponse
    {
        $slug = $workspace->slug;
        $name = $request->string('name')->toString();

        $update->update($user, $workspace, ['name' => $name, 'slug' => $request->input('slug') ?? Str::slug($name)]);

        if ($workspace->slug !== $slug) {
            Notification::make()->success()->title(__('Saved'))->send();

            return Inertia::location((string) Filament::getTenantProfileUrl(['tenant' => $workspace]));
        }

        Inertia::flash('toast', ['status' => 'success', 'title' => __('Saved')]);

        return back();
    }
}

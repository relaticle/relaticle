<?php

declare(strict_types=1);

namespace App\Web\Onboarding\Controllers;

use App\Domain\Onboarding\Actions\StartWorkspace;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Frame\Support\StandalonePage;
use App\Web\Onboarding\Requests\WorkspaceRequest;
use App\Web\Onboarding\ViewModels\NewWorkspaceViewModel;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final readonly class WorkspaceController implements StandalonePage
{
    public function create(#[CurrentUser] User $user): Response|RedirectResponse
    {
        return Gate::allows('create', Workspace::class)
            ? Inertia::render('Onboarding/NewWorkspace', resolve(NewWorkspaceViewModel::class))
            : redirect()->to($this->limitReached($user));
    }

    public function store(WorkspaceRequest $request, #[CurrentUser] User $user, StartWorkspace $start): JsonResponse
    {
        $input = $request->toInput();

        // A first-run tab reaches the limit through the workspace another tab made, and starting again opens that one.
        if (! $input->isFirstRun && Gate::denies('create', Workspace::class)) {
            return response()->json(['url' => $this->limitReached($user)]);
        }

        $workspace = $start->execute($user, $input);

        // The next page counts it once. A later workspace says nothing about where its owner came from.
        if ($workspace->wasRecentlyCreated && $user->ownedWorkspaces()->count() === 1) {
            $request->session()->put('fathom.track_workspace_created', true);
        }

        return response()->json(['url' => route('filament.app.pages.setup', ['tenant' => $workspace->slug])]);
    }

    private function limitReached(User $user): string
    {
        Notification::make()
            ->title(__('filament/pages/workspaces.create_workspace.notifications.workspace_limit_reached.title'))
            ->body(__('filament/pages/workspaces.create_workspace.notifications.workspace_limit_reached.body'))
            ->warning()
            ->send();

        return (string) Filament::getUrl(Filament::getUserDefaultTenant($user));
    }
}

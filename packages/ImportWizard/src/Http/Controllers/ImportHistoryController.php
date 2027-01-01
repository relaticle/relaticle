<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Http\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Enums\WorkspaceCapability;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Settings\Presenters\SettingsMenu;
use Illuminate\Container\Attributes\CurrentUser;
use Inertia\Inertia;
use Inertia\Response;
use Relaticle\ImportWizard\Http\Requests\ImportHistoryRequest;
use Relaticle\ImportWizard\Http\ViewModels\ImportHistoryViewModel;
use Relaticle\ImportWizard\Queries\ImportHistoryQuery;

final readonly class ImportHistoryController
{
    public function index(ImportHistoryRequest $request, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, ImportHistoryQuery $imports, SettingsMenu $menu): Response
    {
        abort_unless($user->hasWorkspaceCapability($workspace->getKey(), WorkspaceCapability::DataImport), 403);

        return Inertia::render('Imports/History', new ImportHistoryViewModel($user, $workspace, $request->selection(), $imports, $menu));
    }
}

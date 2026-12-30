<?php

declare(strict_types=1);

namespace App\Web\Records\Controllers;

use App\Actions\Views\DuplicateSavedView;
use App\Attributes\ActiveWorkspace;
use App\Domain\Records\Queries\TableViewsQuery;
use App\Models\SavedView;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Records\Enums\RecordPage;
use App\Web\Records\Support\RecordListAddress;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

final readonly class RecordTableViewCopyController
{
    public function store(#[RouteParameter('records')] RecordPage $records, #[RouteParameter('view')] string $view, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, TableViewsQuery $views, DuplicateSavedView $duplicate, RecordListAddress $address): RedirectResponse
    {
        $saved = $views->get($user, $workspace, $records->entity())->find($view);

        Inertia::flash('toast', $saved instanceof SavedView
            ? ['status' => 'success', 'title' => __('filament/panel.tables.views.duplicated', ['name' => $duplicate->execute($user, $saved)->name])]
            : ['status' => 'warning', 'title' => __('filament/panel.tables.views.unavailable')]);

        return redirect()->to($address->of($user, $workspace, $records->entity()));
    }
}

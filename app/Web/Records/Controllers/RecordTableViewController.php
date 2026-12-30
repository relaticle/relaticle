<?php

declare(strict_types=1);

namespace App\Web\Records\Controllers;

use App\Actions\Views\DeleteSavedView;
use App\Actions\Views\UpdateSavedView;
use App\Attributes\ActiveWorkspace;
use App\Domain\Records\Actions\CreateTableView;
use App\Domain\Records\Actions\SaveRecordTable;
use App\Domain\Records\Queries\TableViewsQuery;
use App\Models\SavedView;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Records\Enums\RecordPage;
use App\Web\Records\Requests\RecordTableRequest;
use App\Web\Records\Support\RecordListAddress;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

final readonly class RecordTableViewController
{
    public function __construct(private TableViewsQuery $views, private RecordListAddress $address) {}

    public function store(#[RouteParameter('records')] RecordPage $records, RecordTableRequest $request, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, CreateTableView $create): RedirectResponse
    {
        $request->validate(['name' => ['required', 'string', 'max:255']]);

        $view = $create->execute($user, $workspace, $records->entity(), $request->string('name')->toString(), $request->state(), $request->openViewId());
        $this->toast('success', 'created', $view);

        return redirect()->to($this->address->of($user, $workspace, $records->entity()));
    }

    public function update(#[RouteParameter('records')] RecordPage $records, Request $request, #[RouteParameter('view')] string $view, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, UpdateSavedView $update): RedirectResponse
    {
        $request->validate(['name' => ['required', 'string', 'max:255']]);

        $saved = $this->views->get($user, $workspace, $records->entity())->find($view);

        $saved instanceof SavedView
            ? $this->toast('success', 'renamed', $update->execute($user, $saved, ['name' => $request->string('name')->toString()]))
            : $this->toast('warning', 'unavailable');

        return redirect()->to($this->address->of($user, $workspace, $records->entity()));
    }

    public function destroy(#[RouteParameter('records')] RecordPage $records, RecordTableRequest $request, #[RouteParameter('view')] string $view, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, DeleteSavedView $delete, SaveRecordTable $save): RedirectResponse
    {
        $saved = $this->views->get($user, $workspace, $records->entity())->find($view);

        if ($saved instanceof SavedView) {
            $delete->execute($user, $saved);
        }

        if ($request->openViewId() === $view) {
            $save->execute($user, $workspace, $records->entity(), $request->state(), null);
        }

        $saved instanceof SavedView ? $this->toast('success', 'deleted', $saved) : $this->toast('warning', 'unavailable');

        return redirect()->to($this->address->of($user, $workspace, $records->entity()));
    }

    private function toast(string $status, string $key, ?SavedView $view = null): void
    {
        Inertia::flash('toast', ['status' => $status, 'title' => __("filament/panel.tables.views.{$key}", ['name' => $view?->name])]);
    }
}

<?php

declare(strict_types=1);

namespace App\Web\Records\Controllers;

use App\Actions\Views\CreateSavedView;
use App\Actions\Views\DeleteSavedView;
use App\Actions\Views\UpdateSavedView;
use App\Attributes\ActiveWorkspace;
use App\Data\BoardStateData;
use App\Domain\Records\Actions\CreateTableView;
use App\Domain\Records\Actions\SaveRecordTable;
use App\Domain\Records\Queries\RecordViewsQuery;
use App\Enums\SavedViewType;
use App\Models\SavedView;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Records\Enums\RecordPage;
use App\Web\Records\Requests\RecordTableRequest;
use App\Web\Records\Support\OpenPageAddress;
use App\Web\Records\Support\SavedViewAddress;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

final readonly class RecordTableViewController
{
    public function __construct(private RecordViewsQuery $views, private OpenPageAddress $address) {}

    public function store(#[RouteParameter('records')] RecordPage $records, RecordTableRequest $request, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, CreateTableView $create, CreateSavedView $createBoard, SavedViewAddress $viewAddress): RedirectResponse
    {
        $request->validate(['name' => ['required', 'string', 'max:'.SavedView::NAME_MAX_LENGTH], 'type' => ['sometimes', Rule::enum(SavedViewType::class)]]);
        $name = $request->string('name')->toString();

        if ($request->enum('type', SavedViewType::class) === SavedViewType::Board) {
            $view = $createBoard->execute($user, $workspace, $records->entity(), $name, new BoardStateData(filters: ['conditions' => $request->state()->filters['conditions']]));
            $this->toast('success', 'created', $view);

            return redirect()->to($viewAddress->of($view, $workspace));
        }

        $this->toast('success', 'created', $create->execute($user, $workspace, $records->entity(), $name, $request->state(), $request->openViewId()));

        return redirect()->to($this->address->of($request, $records, $user, $workspace));
    }

    public function update(#[RouteParameter('records')] RecordPage $records, Request $request, #[RouteParameter('view')] string $view, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, UpdateSavedView $update): RedirectResponse
    {
        $request->validate(['name' => ['required', 'string', 'max:255']]);

        $saved = $this->views->get($user, $workspace, $records->entity())->find($view);

        try {
            $saved instanceof SavedView
                ? $this->toast('success', 'renamed', $update->execute($user, $saved, ['name' => $request->string('name')->toString()]))
                : $this->toast('warning', 'unavailable');
        } catch (ModelNotFoundException) {
            $this->toast('warning', 'unavailable');
        }

        return redirect()->to($this->address->of($request, $records, $user, $workspace));
    }

    public function destroy(#[RouteParameter('records')] RecordPage $records, RecordTableRequest $request, #[RouteParameter('view')] string $view, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, DeleteSavedView $delete, SaveRecordTable $save): RedirectResponse
    {
        $saved = $this->views->get($user, $workspace, $records->entity())->find($view);

        if ($saved instanceof SavedView) {
            $delete->execute($user, $saved);
        }

        if ($request->openViewId() === $view && ! OpenPageAddress::isBoard($request)) {
            $save->execute($user, $workspace, $records->entity(), $request->state(), null);
        }

        $saved instanceof SavedView ? $this->toast('success', 'deleted', $saved) : $this->toast('warning', 'unavailable');

        return redirect()->to($this->address->of($request, $records, $user, $workspace));
    }

    private function toast(string $status, string $key, ?SavedView $view = null): void
    {
        Inertia::flash('toast', ['status' => $status, 'title' => __("filament/panel.tables.views.{$key}", ['name' => $view?->name])]);
    }
}

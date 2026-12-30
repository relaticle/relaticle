<?php

declare(strict_types=1);

namespace App\Web\Boards\Controllers;

use App\Actions\Views\CreateSavedView;
use App\Attributes\ActiveWorkspace;
use App\Data\TableStateData;
use App\Enums\SavedViewType;
use App\Models\SavedView;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Boards\Support\RequestedBoard;
use App\Web\Records\Enums\RecordPage;
use App\Web\Records\Requests\RecordTableRequest;
use App\Web\Records\Support\SavedViewAddress;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

final readonly class BoardViewController
{
    public function store(#[RouteParameter('records')] RecordPage $records, RecordTableRequest $request, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, RequestedBoard $boards, CreateSavedView $create, SavedViewAddress $address): RedirectResponse
    {
        $request->validate(['name' => ['required', 'string', 'max:'.SavedView::NAME_MAX_LENGTH], 'type' => ['required', Rule::enum(SavedViewType::class)]]);

        $board = $boards->open($request, $records, $user, $workspace);
        $isBoard = $request->enum('type', SavedViewType::class) === SavedViewType::Board;
        $view = $create->execute($user, $workspace, $board->entity, $request->string('name')->toString(), $isBoard ? $board->state : new TableStateData(filters: $board->state->filters));

        Inertia::flash('toast', ['status' => 'success', 'title' => __('filament/panel.tables.views.created', ['name' => $view->name])]);

        return redirect()->to($address->of($view, $workspace));
    }
}

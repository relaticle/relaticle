<?php

declare(strict_types=1);

namespace App\Web\Boards\Controllers;

use App\Actions\Views\SetBoardColumnVisibility;
use App\Attributes\ActiveWorkspace;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Boards\Support\BoardAddress;
use App\Web\Boards\Support\RequestedBoard;
use App\Web\Records\Enums\RecordPage;
use App\Web\Records\Requests\RecordTableRequest;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\RedirectResponse;

final readonly class BoardColumnVisibilityController
{
    public function update(#[RouteParameter('records')] RecordPage $records, RecordTableRequest $request, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, RequestedBoard $boards, #[RouteParameter('column')] string $column, SetBoardColumnVisibility $set, BoardAddress $address): RedirectResponse
    {
        $request->validate(['shown' => ['required', 'boolean']]);

        $board = $boards->open($request, $records, $user, $workspace);
        $set->execute($user, $workspace, $board->entity, $board->field->code, $column, $request->boolean('shown'), $board->view);

        return redirect()->to($address->of($board, $workspace));
    }
}

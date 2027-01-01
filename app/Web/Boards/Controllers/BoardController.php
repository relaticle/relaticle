<?php

declare(strict_types=1);

namespace App\Web\Boards\Controllers;

use App\Actions\Views\SaveBoardState;
use App\Attributes\ActiveWorkspace;
use App\Data\BoardStateData;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Boards\Support\RequestedBoard;
use App\Web\Records\Enums\RecordPage;
use App\Web\Records\Requests\RecordTableRequest;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\RedirectResponse;

final readonly class BoardController
{
    public function update(#[RouteParameter('records')] RecordPage $records, RecordTableRequest $request, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, RequestedBoard $boards, SaveBoardState $save): RedirectResponse
    {
        $board = $boards->open($request, $records, $user, $workspace);

        return $boards->changed($board, $workspace, fn (): BoardStateData => $save->execute($user, $workspace, $board->entity, ['filters' => $board->state->filters, 'sort' => $board->state->sort, 'grouping' => $board->state->grouping], $board->view));
    }
}

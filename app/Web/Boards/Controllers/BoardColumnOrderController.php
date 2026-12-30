<?php

declare(strict_types=1);

namespace App\Web\Boards\Controllers;

use App\Actions\Views\ReorderBoardStages;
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

final readonly class BoardColumnOrderController
{
    public function update(#[RouteParameter('records')] RecordPage $records, RecordTableRequest $request, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, RequestedBoard $boards, ReorderBoardStages $reorder, BoardAddress $address): RedirectResponse
    {
        $request->validate(['order' => ['required', 'array'], 'order.*' => ['string']]);

        $board = $boards->open($request, $records, $user, $workspace);
        $known = array_values(array_filter($request->array('order'), static fn (string $id): bool => $board->column($id)?->isNoValue() === false));
        $reorder->execute($user, $workspace, $board->entity, $known, $board->view, $board->field->code);

        return redirect()->to($address->of($board, $workspace));
    }
}

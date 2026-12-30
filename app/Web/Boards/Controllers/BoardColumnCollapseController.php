<?php

declare(strict_types=1);

namespace App\Web\Boards\Controllers;

use App\Actions\Views\ExpandBoardColumns;
use App\Actions\Views\SaveBoardState;
use App\Actions\Views\SetBoardColumnCollapsed;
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

/**
 * Collapses or expands one column, or all of them when the address names none.
 */
final readonly class BoardColumnCollapseController
{
    public function __construct(private SetBoardColumnCollapsed $set, private ExpandBoardColumns $expand, private SaveBoardState $save) {}

    public function update(#[RouteParameter('records')] RecordPage $records, RecordTableRequest $request, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, RequestedBoard $boards, BoardAddress $address, #[RouteParameter('column')] ?string $column = null): RedirectResponse
    {
        $request->validate(['collapsed' => ['required', 'boolean']]);

        $board = $boards->open($request, $records, $user, $workspace);
        $isCollapsed = $request->boolean('collapsed');

        match (true) {
            $column !== null => $this->set->execute($user, $workspace, $board->entity, $board->field->code, $column, $isCollapsed, $board->view),
            $isCollapsed => $this->save->execute($user, $workspace, $board->entity, ['columns_collapsed' => true], $board->view),
            default => $this->expand->execute($user, $workspace, $board->entity, $board->field->code, $board->view),
        };

        return redirect()->to($address->of($board, $workspace));
    }
}

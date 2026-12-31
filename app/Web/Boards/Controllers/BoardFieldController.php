<?php

declare(strict_types=1);

namespace App\Web\Boards\Controllers;

use App\Actions\Views\SetBoardColumnField;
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
 * Makes the columns from the options of another attribute.
 */
final readonly class BoardFieldController
{
    public function update(#[RouteParameter('records')] RecordPage $records, RecordTableRequest $request, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, RequestedBoard $boards, SetBoardColumnField $set, BoardAddress $address): RedirectResponse
    {
        $request->validate(['field' => ['required', 'string']]);

        $board = $boards->open($request, $records, $user, $workspace);
        $set->execute($user, $workspace, $board->entity, $request->string('field')->toString(), $board->view);

        return redirect()->to($address->of($board, $workspace));
    }
}

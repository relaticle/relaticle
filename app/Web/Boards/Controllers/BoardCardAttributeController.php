<?php

declare(strict_types=1);

namespace App\Web\Boards\Controllers;

use App\Actions\Views\SaveBoardState;
use App\Actions\Views\SetCardAttributes;
use App\Attributes\ActiveWorkspace;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Boards\Presenters\CardAttributes;
use App\Web\Boards\Support\BoardAddress;
use App\Web\Boards\Support\RequestedBoard;
use App\Web\Records\Enums\RecordPage;
use App\Web\Records\Requests\RecordTableRequest;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\RedirectResponse;

/**
 * Sets what the cards say, in order. Without a list the cards say again what they say by default.
 */
final readonly class BoardCardAttributeController
{
    public function update(#[RouteParameter('records')] RecordPage $records, RecordTableRequest $request, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, RequestedBoard $boards, CardAttributes $attributes, SetCardAttributes $set, SaveBoardState $save, BoardAddress $address): RedirectResponse
    {
        $request->validate(['attributes' => ['present', 'nullable', 'array'], 'attributes.*' => ['string']]);

        $board = $boards->open($request, $records, $user, $workspace);

        if ($request->input('attributes') === null) {
            $save->execute($user, $workspace, $board->entity, ['card_attributes' => null], $board->view);

            return redirect()->to($address->of($board, $workspace));
        }

        $offered = array_keys($attributes->offered($board, $user, $workspace));
        $asked = array_values(array_intersect($request->array('attributes'), $offered));

        // An attribute the page could not draw, such as the one that makes the columns, keeps its place at the end.
        $set->execute($user, $workspace, $board->entity, static fn (array $kept): array => [...$asked, ...array_diff($kept, $offered)], $board->view, $board->grouping?->value);

        return redirect()->to($address->of($board, $workspace));
    }
}

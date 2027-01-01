<?php

declare(strict_types=1);

namespace App\Web\Boards\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Domain\Boards\Actions\CreateCard;
use App\Domain\Boards\Actions\MoveCard;
use App\Domain\Boards\Data\CardMove;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Boards\Support\BoardAddress;
use App\Web\Boards\Support\RequestedBoard;
use App\Web\Records\Enums\RecordPage;
use App\Web\Records\Presenters\RecordOptions;
use App\Web\Records\Requests\RecordFormRequest;
use App\Web\Records\Requests\RecordTableRequest;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

final readonly class BoardCardController
{
    public function __construct(private RequestedBoard $boards) {}

    public function store(#[RouteParameter('records')] RecordPage $records, RecordFormRequest $request, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, CreateCard $create, RecordOptions $options): JsonResponse
    {
        $request->validate(['column' => ['nullable', 'string']]);

        $board = $this->boards->open($request, $records, $user, $workspace);
        $created = $create->execute($user, $workspace, $board, $request->toInput(), $request->filled('column') ? $request->string('column')->toString() : null);

        return response()->json($options->found($board->entity, [(string) $created->getKey()])[0], 201);
    }

    public function update(#[RouteParameter('records')] RecordPage $records, RecordTableRequest $request, #[RouteParameter('card')] string $card, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, MoveCard $move, BoardAddress $address): RedirectResponse
    {
        $request->validate([
            'column' => ['required', 'string'],
            'after' => ['nullable', 'string'],
            'atBottom' => ['boolean'],
            'fromLane' => ['nullable', 'string'],
            'toLane' => ['nullable', 'string'],
        ]);

        $board = $this->boards->open($request, $records, $user, $workspace);
        $move->execute($user, $workspace, $board, new CardMove(
            card: $card,
            column: $request->string('column')->toString(),
            after: $request->input('after'),
            isAtBottom: $request->boolean('atBottom'),
            fromLane: $request->input('fromLane'),
            toLane: $request->input('toLane'),
        ));

        return redirect()->to($address->of($board, $workspace));
    }
}

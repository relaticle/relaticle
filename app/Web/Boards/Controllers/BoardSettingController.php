<?php

declare(strict_types=1);

namespace App\Web\Boards\Controllers;

use App\Actions\Views\SaveBoardState;
use App\Attributes\ActiveWorkspace;
use App\Enums\BoardCardSize;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Boards\Support\BoardAddress;
use App\Web\Boards\Support\RequestedBoard;
use App\Web\Records\Enums\RecordPage;
use App\Web\Records\Requests\RecordTableRequest;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\Rule;

/**
 * How every card of the board looks.
 */
final readonly class BoardSettingController
{
    public function update(#[RouteParameter('records')] RecordPage $records, RecordTableRequest $request, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, RequestedBoard $boards, SaveBoardState $save, BoardAddress $address): RedirectResponse
    {
        $request->validate([
            'cardSize' => ['sometimes', Rule::enum(BoardCardSize::class)],
            'showLabels' => ['sometimes', 'boolean'],
            'hideEmpty' => ['sometimes', 'boolean'],
        ]);

        $board = $boards->open($request, $records, $user, $workspace);
        $save->execute($user, $workspace, $board->entity, array_filter([
            'card_size' => $request->enum('cardSize', BoardCardSize::class),
            'show_labels' => $request->has('showLabels') ? $request->boolean('showLabels') : null,
            'hide_empty' => $request->has('hideEmpty') ? $request->boolean('hideEmpty') : null,
        ], static fn (mixed $value): bool => $value !== null), $board->view);

        return redirect()->to($address->of($board, $workspace));
    }
}

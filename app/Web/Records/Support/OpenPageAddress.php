<?php

declare(strict_types=1);

namespace App\Web\Records\Support;

use App\Domain\Boards\Queries\OpenedBoardQuery;
use App\Domain\Records\Queries\RecordViewsQuery;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Boards\Support\BoardAddress;
use App\Web\Records\Enums\RecordPage;
use Illuminate\Http\Request;

/**
 * Where a member stands, on the list or on the board, after a change to the views that both offer.
 */
final readonly class OpenPageAddress
{
    public function __construct(
        private RecordListAddress $list,
        private BoardAddress $board,
        private OpenedBoardQuery $boards,
        private RecordViewsQuery $views,
    ) {}

    public function of(Request $request, RecordPage $records, User $user, Workspace $workspace): string
    {
        $entity = $records->entity();

        if (! self::isBoard($request)) {
            return $this->list->of($user, $workspace, $entity);
        }

        $view = $this->views->get($user, $workspace, $entity)->board($request->filled('view') ? $request->string('view')->toString() : null);

        return $this->board->of($this->boards->get($user, $workspace, $entity, $view), $workspace);
    }

    public static function isBoard(Request $request): bool
    {
        return $request->boolean('board');
    }
}

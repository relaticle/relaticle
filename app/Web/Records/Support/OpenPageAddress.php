<?php

declare(strict_types=1);

namespace App\Web\Records\Support;

use App\Domain\Boards\Data\OpenedBoard;
use App\Domain\Boards\Queries\OpenedBoardQuery;
use App\Domain\Records\Data\RecordViews;
use App\Domain\Records\Queries\RecordViewsQuery;
use App\Enums\CrmEntity;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CanonicalRecordUrl;
use App\Web\Boards\Support\BoardAddress;
use App\Web\Records\Enums\RecordPage;
use Illuminate\Http\Request;
use Illuminate\Routing\UrlGenerator;

/**
 * Where a member stands, on the list, the board or the cards, after a change to the views that all of them offer.
 */
final readonly class OpenPageAddress
{
    public function __construct(
        private RecordListAddress $list,
        private BoardAddress $board,
        private OpenedBoardQuery $boards,
        private RecordViewsQuery $views,
        private CanonicalRecordUrl $urls,
        private UrlGenerator $generator,
    ) {}

    public function of(Request $request, RecordPage $records, User $user, Workspace $workspace): string
    {
        $entity = $records->entity();

        return match ($request->string('layout')->toString()) {
            RecordViews::BOARD => $this->board->of($this->openBoard($request, $entity, $user, $workspace), $workspace),
            // The cards keep all they show in their address.
            RecordViews::CARDS => $this->generator->previous($this->urls->recordsUrl($entity, $workspace, ['view' => RecordViews::CARDS])),
            default => $this->list->of($user, $workspace, $entity),
        };
    }

    public static function isBoard(Request $request): bool
    {
        return $request->string('layout')->toString() === RecordViews::BOARD;
    }

    private function openBoard(Request $request, CrmEntity $entity, User $user, Workspace $workspace): OpenedBoard
    {
        $views = $this->views->get($user, $workspace, $entity);

        return $this->boards->get($user, $workspace, $entity, $views, $views->board($request->filled('view') ? $request->string('view')->toString() : null));
    }
}

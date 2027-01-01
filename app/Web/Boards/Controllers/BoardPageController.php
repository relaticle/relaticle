<?php

declare(strict_types=1);

namespace App\Web\Boards\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Domain\Boards\Data\BoardReach;
use App\Domain\Boards\Data\OpenedBoard;
use App\Domain\Boards\Queries\OpenedBoardQuery;
use App\Domain\Records\Data\RecordViews;
use App\Domain\Records\Queries\RecordViewsQuery;
use App\Models\SavedView;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CanonicalRecordUrl;
use App\Web\Boards\Presenters\BoardCards;
use App\Web\Boards\Presenters\BoardProps;
use App\Web\Boards\ViewModels\BoardViewModel;
use App\Web\Records\Enums\RecordPage;
use App\Web\Records\Presenters\RecordCollectionProps;
use App\Web\Records\Presenters\RecordTableProps;
use App\Web\Records\Presenters\RecordViewEntries;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;

final readonly class BoardPageController
{
    private const int MOST = 1000;

    public function __construct(private OpenedBoardQuery $boards, private RecordViewsQuery $views, private CanonicalRecordUrl $urls) {}

    public function index(Request $request, #[RouteParameter('records')] RecordPage $records, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, BoardProps $props, BoardCards $cards, RecordTableProps $table, RecordCollectionProps $collection, RecordViewEntries $entries): Response|RedirectResponse
    {
        $entity = $records->entity();
        $views = $this->views->get($user, $workspace, $entity);
        $asked = $request->filled('view') ? $request->string('view')->toString() : null;

        // Views of the layout itself, from links made before a board had an address of its own.
        $asked = in_array($asked, [SavedView::BUILT_IN_LIST_LINK, 'board', 'cards'], true) ? null : $asked;
        $view = $views->board($asked);

        if ($asked !== null && ! $view instanceof SavedView) {
            return $this->elsewhere($records, $workspace, $views->table($asked));
        }

        $board = $view instanceof SavedView ? $this->boards->get($user, $workspace, $entity, $views, $view) : $this->own($request, $records, $user, $workspace, $views);

        return Inertia::render('Boards/Index', new BoardViewModel($records, $user, $workspace, $board, $props->asTable($board, $workspace, $views), $this->reach($request), $props, $cards, $table, $collection, $entries));
    }

    /** Filters, a sort or lanes in the address stand in for the ones the member left. */
    private function own(Request $request, RecordPage $records, User $user, Workspace $workspace, RecordViews $views): OpenedBoard
    {
        if (! $request->anyFilled(['filters', 'sort', 'groupBy'])) {
            return $this->boards->get($user, $workspace, $records->entity(), $views);
        }

        $asked = $this->boards->get($user, $workspace, $records->entity(), $views, asked: ['filters' => $request->query('filters'), 'sort' => $request->query('sort'), 'grouping' => $request->query('groupBy')]);

        return $asked->isArranged() ? $asked : $this->boards->get($user, $workspace, $records->entity(), $views);
    }

    private function elsewhere(RecordPage $records, Workspace $workspace, ?SavedView $table): RedirectResponse
    {
        if ($table instanceof SavedView) {
            return redirect()->to($this->urls->listPageUrl($records->entity(), $workspace, ['view' => $table->getKey()]));
        }

        Inertia::flash('toast', ['status' => 'warning', 'title' => __('filament/panel.tables.views.unavailable')]);

        return redirect()->to($this->urls->boardPageUrl($records->entity(), $workspace));
    }

    /** The page says how far it has read in a header, which also reaches the answer to a change. */
    private function reach(Request $request): BoardReach
    {
        $reach = json_decode((string) $request->header('X-Board-Reach'), true);
        $reach = is_array($reach) ? $reach : [];

        return new BoardReach(
            cards: array_map(static fn (mixed $cards): int => min((int) $cards, self::MOST), array_filter(Arr::wrap($reach['cards'] ?? []), is_numeric(...))),
            lanes: min(max(BoardReach::LANES, is_numeric($reach['lanes'] ?? null) ? (int) $reach['lanes'] : 0), self::MOST),
            unfolded: array_values(array_filter(Arr::wrap($reach['unfolded'] ?? []), is_string(...))),
        );
    }
}

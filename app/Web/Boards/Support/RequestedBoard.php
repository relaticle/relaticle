<?php

declare(strict_types=1);

namespace App\Web\Boards\Support;

use App\Data\TableStateData;
use App\Domain\Boards\Data\OpenedBoard;
use App\Domain\Boards\Queries\OpenedBoardQuery;
use App\Domain\Records\Queries\RecordViewsQuery;
use App\Enums\CrmEntity;
use App\Models\SavedView;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CanonicalRecordUrl;
use App\Web\Records\Enums\RecordPage;
use App\Web\Records\Requests\RecordTableRequest;
use Closure;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * The board a member changes, the way it stands on their screen.
 */
final readonly class RequestedBoard
{
    public function __construct(private OpenedBoardQuery $boards, private RecordViewsQuery $views, private CanonicalRecordUrl $urls, private BoardAddress $address) {}

    public function open(Request $request, RecordPage $records, User $user, Workspace $workspace): OpenedBoard
    {
        $entity = $records->entity();
        $asked = $request->filled('view') ? $request->string('view')->toString() : null;
        $views = $this->views->get($user, $workspace, $entity);
        $view = $views->board($asked);

        if ($asked !== null && ! $view instanceof SavedView) {
            abort_if($request->expectsJson(), 404);

            throw new HttpResponseException($this->withoutView($entity, $workspace));
        }

        $state = $request instanceof RecordTableRequest ? $request->state() : null;

        return $this->boards->get($user, $workspace, $entity, $views, $view, $state instanceof TableStateData
            ? ['filters' => $state->filters, 'sort' => $state->sort, 'grouping' => $state->grouping]
            : null);
    }

    /**
     * Another tab can delete the view while this one changes it.
     *
     * @param  Closure(): mixed  $change
     */
    public function changed(OpenedBoard $board, Workspace $workspace, Closure $change): RedirectResponse
    {
        try {
            $change();
        } catch (ModelNotFoundException $exception) {
            throw_unless($exception->getModel() === SavedView::class, $exception);

            return $this->withoutView($board->entity, $workspace);
        }

        return redirect()->to($this->address->of($board, $workspace));
    }

    private function withoutView(CrmEntity $entity, Workspace $workspace): RedirectResponse
    {
        Inertia::flash('toast', ['status' => 'warning', 'title' => __('filament/panel.tables.views.unavailable')]);

        return redirect()->to($this->urls->boardPageUrl($entity, $workspace));
    }
}

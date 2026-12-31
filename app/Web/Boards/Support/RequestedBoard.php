<?php

declare(strict_types=1);

namespace App\Web\Boards\Support;

use App\Data\TableStateData;
use App\Domain\Boards\Data\OpenedBoard;
use App\Domain\Boards\Queries\OpenedBoardQuery;
use App\Domain\Records\Queries\RecordViewsQuery;
use App\Models\SavedView;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CanonicalRecordUrl;
use App\Web\Records\Enums\RecordPage;
use App\Web\Records\Requests\RecordTableRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * The board a member changes, the way it stands on their screen.
 */
final readonly class RequestedBoard
{
    public function __construct(private OpenedBoardQuery $boards, private RecordViewsQuery $views, private CanonicalRecordUrl $urls) {}

    public function open(Request $request, RecordPage $records, User $user, Workspace $workspace): OpenedBoard
    {
        $entity = $records->entity();
        $asked = $request->filled('view') ? $request->string('view')->toString() : null;
        $view = $this->views->get($user, $workspace, $entity)->board($asked);

        if ($asked !== null && ! $view instanceof SavedView) {
            abort_if($request->expectsJson(), 404);
            Inertia::flash('toast', ['status' => 'warning', 'title' => __('filament/panel.tables.views.unavailable')]);

            throw new HttpResponseException(redirect()->to($this->urls->boardPageUrl($entity, $workspace)));
        }

        $state = $request instanceof RecordTableRequest ? $request->state() : null;

        return $this->boards->get($user, $workspace, $entity, $view, $state instanceof TableStateData
            ? ['filters' => $state->filters, 'sort' => $state->sort, 'grouping' => $state->grouping]
            : null);
    }
}

<?php

declare(strict_types=1);

namespace App\Web\Notes\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Domain\Records\Data\OpenedTable;
use App\Domain\Records\Data\RecordViews;
use App\Domain\Records\Queries\RecordViewsQuery;
use App\Enums\CrmEntity;
use App\Models\Note;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CanonicalRecordUrl;
use App\Web\Notes\Presenters\NoteCards;
use App\Web\Notes\Support\RequestedNotes;
use App\Web\Notes\ViewModels\NoteCardsViewModel;
use App\Web\Records\Enums\RecordPage;
use App\Web\Records\Presenters\RecordCollectionProps;
use App\Web\Records\Presenters\RecordTableProps;
use App\Web\Records\Presenters\RecordViewEntries;
use App\Web\Records\Support\OpenFormAddress;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Inertia\Support\Header;

final readonly class NoteCardsController
{
    public function index(Request $request, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, RequestedNotes $requested, RecordViewsQuery $views, CanonicalRecordUrl $urls, NoteCards $cards, RecordTableProps $table, RecordCollectionProps $collection, RecordViewEntries $entries): Response|RedirectResponse
    {
        Gate::authorize('viewAny', Note::class);

        // Links made before an open form had an address of its own.
        if ($request->filled('tableActionRecord')) {
            return redirect()->to(OpenFormAddress::of($request, RecordPage::Notes));
        }

        $found = $views->get($user, $workspace, CrmEntity::Note);
        $isBareArrival = $request->query->count() === 0 && ! $request->hasHeader(Header::PARTIAL_COMPONENT);

        if ($isBareArrival && $found->order[0] !== RecordViews::CARDS) {
            return redirect()->to($urls->listPageUrl(CrmEntity::Note, $workspace));
        }

        return Inertia::render('Notes/Index', new NoteCardsViewModel(
            $user,
            $workspace,
            new OpenedTable($requested->state($request, $user, $workspace), [], null, $found),
            $requested->search($request),
            max(1, $request->integer('page', 1)),
            $cards,
            $table,
            $collection,
            $entries,
        ));
    }
}

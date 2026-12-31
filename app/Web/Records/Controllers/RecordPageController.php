<?php

declare(strict_types=1);

namespace App\Web\Records\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Domain\Records\Actions\OpenRecordTable;
use App\Domain\Records\Actions\OpenTableView;
use App\Domain\Records\Queries\RecordsQuery;
use App\Domain\Records\Queries\RecordViewsQuery;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CanonicalRecordUrl;
use App\Support\RecentRecords;
use App\Web\Boards\Controllers\BoardPageController;
use App\Web\Records\Enums\RecordPage;
use App\Web\Records\Presenters\RecordCollectionProps;
use App\Web\Records\Presenters\RecordPageDetails;
use App\Web\Records\Presenters\RecordPageProps;
use App\Web\Records\Presenters\RecordTableProps;
use App\Web\Records\Presenters\RecordViewEntries;
use App\Web\Records\Support\OpenFormAddress;
use App\Web\Records\Support\RecordListAddress;
use App\Web\Records\ViewModels\RecordListViewModel;
use App\Web\Records\ViewModels\RecordPageViewModel;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Inertia\Support\Header;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

final readonly class RecordPageController
{
    public const string OPENED = 'records.opened';

    public function index(Request $request, #[RouteParameter('records')] RecordPage $records, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, OpenRecordTable $open, OpenTableView $openView, RecordViewsQuery $views, RecordListAddress $address, RecordTableProps $table, RecordCollectionProps $collection, RecordViewEntries $entries, CanonicalRecordUrl $urls): Response|RedirectResponse
    {
        // Links made before an open form had an address of its own.
        if ($records->opensInForm() && $request->filled('tableActionRecord')) {
            return redirect()->to(OpenFormAddress::of($request, $records));
        }

        $isBareArrival = $request->query->count() === 0 && ! $request->hasHeader(Header::PARTIAL_COMPONENT) && ! $request->session()->has(self::OPENED);

        if ($records->entity()->boardFieldCode() !== null && ($isBareArrival || $request->query->has('view'))) {
            $found = $views->get($user, $workspace, $records->entity());
            $key = $isBareArrival ? $found->order[0] : $request->string('view')->toString();

            if ($found->hasBoard() && $found->isBoard($key)) {
                return $this->board($request, $records, $urls->boardPageUrl($records->entity(), $workspace, array_filter(['view' => $found->board($key)?->getKey()])));
            }
        }

        if ($request->query->has('view')) {
            if (! $openView->execute($user, $workspace, $records->entity(), $request->string('view')->toString())) {
                Inertia::flash('toast', ['status' => 'warning', 'title' => __('filament/panel.tables.views.unavailable')]);
            }

            $target = $address->of($user, $workspace, $records->entity());

            if (parse_url($target, PHP_URL_QUERY) !== $request->getQueryString()) {
                $request->session()->flash(self::OPENED, true);

                return redirect()->to($target);
            }
        }

        $opened = $open->execute($user, $workspace, $records->entity(), $request->query->all(), $isBareArrival, remembers: ! $request->prefetch());

        // Read ahead of the click, a list that would change what the member kept has to wait for it.
        abort_unless($opened->isRemembered, response()->noContent(HttpResponse::HTTP_TOO_EARLY));

        return Inertia::render('Records/Index', new RecordListViewModel($records, $user, $workspace, $opened, max(1, $request->integer('page', 1)), $table, $collection, $entries));
    }

    public function show(Request $request, #[RouteParameter('records')] RecordPage $records, #[RouteParameter('record')] string $record, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, RecordsQuery $query, RecentRecords $recent, RecordPageProps $page, RecordPageDetails $details, CanonicalRecordUrl $urls): Response
    {
        $found = $query->findWithValues($workspace, $records->entity(), $record);
        Gate::authorize('view', $found);

        if (! $request->prefetch()) {
            $recent->remember($found->workspace_id, $found->getMorphClass(), (string) $found->getKey());
        }

        return Inertia::render('Records/Show', new RecordPageViewModel($records, $found, $user, $workspace, $page, $details, $urls));
    }

    /**
     * A visit inside the app gets the board at once, under the address a redirect would lead to.
     */
    private function board(Request $request, RecordPage $records, string $url): Response|RedirectResponse
    {
        if (! $request->inertia()) {
            return redirect()->to($url);
        }

        $board = Request::create($url);
        $request->query->replace($board->query->all());

        Inertia::resolveUrlUsing(static fn (): string => $board->getRequestUri());

        try {
            return app()->call(BoardPageController::class.'@index', ['records' => $records]);
        } finally {
            Inertia::resolveUrlUsing();
        }
    }
}

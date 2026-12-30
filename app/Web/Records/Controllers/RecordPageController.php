<?php

declare(strict_types=1);

namespace App\Web\Records\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Domain\Records\Actions\OpenRecordTable;
use App\Domain\Records\Actions\OpenTableView;
use App\Domain\Records\Queries\RecordsQuery;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CanonicalRecordUrl;
use App\Support\RecentRecords;
use App\Web\Records\Enums\RecordPage;
use App\Web\Records\Presenters\RecordForm;
use App\Web\Records\Presenters\RecordPageDetails;
use App\Web\Records\Presenters\RecordPageProps;
use App\Web\Records\Presenters\RecordTableProps;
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

final readonly class RecordPageController
{
    public const string OPENED = 'records.opened';

    public function index(Request $request, #[RouteParameter('records')] RecordPage $records, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, OpenRecordTable $open, OpenTableView $openView, RecordListAddress $address, RecordTableProps $table, RecordForm $form, CanonicalRecordUrl $urls): Response|RedirectResponse
    {
        // Links made before a task had an address of its own.
        if ($records->opensInForm() && $request->filled('tableActionRecord')) {
            return redirect()->to($urls->buildOrFail($records->entity(), $request->string('tableActionRecord')->toString(), $workspace));
        }

        if ($request->query->has('view')) {
            if (! $openView->execute($user, $workspace, $records->entity(), $request->string('view')->toString())) {
                Inertia::flash('toast', ['status' => 'warning', 'title' => __('filament/panel.tables.views.unavailable')]);
            }

            $request->session()->flash(self::OPENED, true);

            return redirect()->to($address->of($user, $workspace, $records->entity()));
        }

        $isBareArrival = $request->query->count() === 0 && ! $request->hasHeader(Header::PARTIAL_COMPONENT) && ! $request->session()->has(self::OPENED);
        $opened = $open->execute($user, $workspace, $records->entity(), $request->query->all(), $isBareArrival);

        return Inertia::render('Records/Index', new RecordListViewModel($records, $user, $workspace, $opened, max(1, $request->integer('page', 1)), $table, $form, $urls));
    }

    public function show(#[RouteParameter('records')] RecordPage $records, #[RouteParameter('record')] string $record, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, RecordsQuery $query, RecentRecords $recent, RecordPageProps $page, RecordPageDetails $details, CanonicalRecordUrl $urls): Response
    {
        $found = $query->findWithValues($workspace, $records->entity(), $record);
        Gate::authorize('view', $found);
        $recent->remember($found->workspace_id, $found->getMorphClass(), (string) $found->getKey());

        return Inertia::render('Records/Show', new RecordPageViewModel($records, $found, $user, $workspace, $page, $details, $urls));
    }
}

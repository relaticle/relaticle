<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Domain\Records\Queries\RecordsQuery;
use App\Domain\Records\Support\RecordTable;
use App\Models\User;
use App\Models\Workspace;
use App\Support\PageLinks;
use App\Web\Records\Enums\RecordPage;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Relaticle\EmailIntegration\Models\Meeting;
use Relaticle\EmailIntegration\Queries\RecordMeetingsQuery;
use Relaticle\EmailIntegration\Services\EmailVisibilityService;
use Relaticle\EmailIntegration\Services\MeetingPresenter;

final readonly class RecordMeetingController
{
    public function __construct(
        private RecordsQuery $query,
        private RecordMeetingsQuery $meetings,
        private MeetingPresenter $presenter,
    ) {}

    public function index(#[RouteParameter('records')] RecordPage $records, Request $request, #[RouteParameter('record')] string $record, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, EmailVisibilityService $visibility): JsonResponse
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:1000'],
            'when' => ['nullable', Rule::in(['upcoming', 'past'])],
            'sort' => ['nullable', Rule::in(['starts_at:asc', 'starts_at:desc'])],
        ]);

        $found = $this->query->find($workspace, $records->entity(), $record);
        Gate::authorize('view', $found);
        Gate::authorize('viewAny', Meeting::class);

        $meetings = $this->meetings->paginate($user, $found, [
            'search' => $request->string('search')->toString(),
            'when' => $request->input('when'),
            'direction' => $request->input('sort') === 'starts_at:asc' ? 'asc' : 'desc',
        ], in_array($request->integer('perPage'), RecordTable::PAGE_SIZES, true) ? $request->integer('perPage') : RecordTable::PAGE_SIZES[0], max(1, $request->integer('page', 1)));

        return response()->json([
            'data' => array_map(fn (Meeting $meeting): array => $this->presenter->row($user, $meeting), $meetings->items()),
            'hidden' => $visibility->recordMailboxHiddenCopy($found),
            'canUnlink' => $user->can('update', $found),
            ...PageLinks::of($meetings),
        ]);
    }

    public function show(#[RouteParameter('records')] RecordPage $records, #[RouteParameter('record')] string $record, #[RouteParameter('meeting')] string $meeting, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace): JsonResponse
    {
        $found = $this->meetings->for($user, $this->query->find($workspace, $records->entity(), $record))->findOrFail($meeting);
        Gate::authorize('view', $found);
        Gate::authorize('viewAny', Meeting::class);

        return response()->json($this->presenter->detail($user, $workspace, $found));
    }
}

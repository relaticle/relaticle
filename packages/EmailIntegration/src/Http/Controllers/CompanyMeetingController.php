<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Controllers;

use App\Models\User;
use App\Services\Companies\CompaniesTable;
use App\Support\PageLinks;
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

final readonly class CompanyMeetingController
{
    public function __construct(
        private CompaniesTable $table,
        private RecordMeetingsQuery $meetings,
        private MeetingPresenter $presenter,
    ) {}

    public function index(Request $request, #[RouteParameter('company')] string $company, #[CurrentUser] User $user, EmailVisibilityService $visibility): JsonResponse
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:1000'],
            'when' => ['nullable', Rule::in(['upcoming', 'past'])],
            'sort' => ['nullable', Rule::in(['starts_at:asc', 'starts_at:desc'])],
        ]);

        $record = $this->table->company($company);
        Gate::authorize('view', $record);
        Gate::authorize('viewAny', Meeting::class);

        $meetings = $this->meetings->paginate($user, $record, [
            'search' => $request->string('search')->toString(),
            'when' => $request->input('when'),
            'direction' => $request->input('sort') === 'starts_at:asc' ? 'asc' : 'desc',
        ], in_array($request->integer('perPage'), CompaniesTable::PAGE_SIZES, true) ? $request->integer('perPage') : CompaniesTable::PAGE_SIZES[0], max(1, $request->integer('page', 1)));

        return response()->json([
            'data' => array_map(fn (Meeting $meeting): array => $this->presenter->row($user, $meeting), $meetings->items()),
            'hidden' => $visibility->recordMailboxHiddenCopy($record),
            'canUnlink' => $user->can('update', $record),
            ...PageLinks::of($meetings),
        ]);
    }

    public function show(#[RouteParameter('company')] string $company, #[RouteParameter('meeting')] string $meeting, #[CurrentUser] User $user): JsonResponse
    {
        $found = $this->meetings->for($user, $this->table->company($company))->findOrFail($meeting);
        Gate::authorize('view', $found);
        Gate::authorize('viewAny', Meeting::class);

        return response()->json($this->presenter->detail($user, $this->table->workspace(), $found));
    }
}

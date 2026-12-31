<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Records\Enums\RecordPage;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Relaticle\EmailIntegration\Queries\OpenedMeetingQuery;
use Relaticle\EmailIntegration\Services\MeetingPresenter;

final readonly class MeetingController
{
    public function show(#[RouteParameter('records')] ?RecordPage $records, #[RouteParameter('record')] ?string $record, #[RouteParameter('meeting')] string $meeting, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, OpenedMeetingQuery $meetings, MeetingPresenter $presenter): JsonResponse
    {
        $found = $meetings->find($user, $workspace, $records?->entity(), $record, $meeting);
        Gate::authorize('view', $found);

        return response()->json($presenter->detail($user, $workspace, $found));
    }
}

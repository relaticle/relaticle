<?php

declare(strict_types=1);

namespace App\Web\Workspaces\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Domain\Workspaces\Queries\AuditTrailQuery;
use App\Models\Workspace;
use App\Support\ActivityLog\ActivityChangeSummary;
use App\Web\Workspaces\ViewModels\ActivityViewModel;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final readonly class ActivityController
{
    public function index(#[ActiveWorkspace] Workspace $workspace): Response
    {
        Gate::authorize('viewActivity', $workspace);

        return Inertia::render('Workspace/Activity', resolve(ActivityViewModel::class));
    }

    /**
     * Every change of one save, in full.
     */
    public function show(#[ActiveWorkspace] Workspace $workspace, #[RouteParameter('activity')] string $activity, AuditTrailQuery $trail): JsonResponse
    {
        Gate::authorize('viewActivity', $workspace);

        return response()->json(ActivityChangeSummary::for($trail->find($workspace, (int) $activity)));
    }
}

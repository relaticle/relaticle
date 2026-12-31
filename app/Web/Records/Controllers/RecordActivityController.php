<?php

declare(strict_types=1);

namespace App\Web\Records\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Domain\Records\Queries\RecordsQuery;
use App\Models\Workspace;
use App\Web\Records\Enums\RecordPage;
use App\Web\Records\Presenters\RecordActivity;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final readonly class RecordActivityController
{
    private const int LISTED = 20;

    public function index(#[RouteParameter('records')] RecordPage $records, Request $request, #[RouteParameter('record')] string $record, #[ActiveWorkspace] Workspace $workspace, RecordsQuery $query, RecordActivity $activity): JsonResponse
    {
        $found = $query->find($workspace, $records->entity(), $record);
        Gate::authorize('view', $found);

        return response()->json($activity->byWeek($found, max(self::LISTED, $request->integer('count'))));
    }
}

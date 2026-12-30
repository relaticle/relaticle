<?php

declare(strict_types=1);

namespace App\Web\Records\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Domain\Records\Queries\RecordsQuery;
use App\Models\CustomAttribute;
use App\Models\Workspace;
use App\Support\CustomAttributes\WorkspaceCustomAttributes;
use App\Web\Records\Enums\RecordPage;
use App\Web\Records\Presenters\RecordCells;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

final readonly class RecordLinkController
{
    public function index(#[RouteParameter('records')] RecordPage $records, #[RouteParameter('record')] string $record, #[RouteParameter('attribute')] string $attribute, #[ActiveWorkspace] Workspace $workspace, RecordsQuery $query, RecordCells $cells, WorkspaceCustomAttributes $attributes): JsonResponse
    {
        $found = $query->find($workspace, $records->entity(), $record);
        Gate::authorize('view', $found);

        $linked = $attributes->forEntity($workspace, $records->entity()->value)->firstWhere('id', $attribute);

        return response()->json($linked instanceof CustomAttribute ? $cells->linkedRecords($found, $linked) : []);
    }
}

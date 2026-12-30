<?php

declare(strict_types=1);

namespace App\Web\Records\Controllers;

use App\Domain\Records\Support\RecordTable;
use App\Models\CustomAttribute;
use App\Support\CustomAttributes\WorkspaceCustomAttributes;
use App\Web\Records\Enums\RecordPage;
use App\Web\Records\Presenters\RecordCells;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

final readonly class RecordLinkController
{
    public function index(#[RouteParameter('records')] RecordPage $records, #[RouteParameter('record')] string $record, #[RouteParameter('attribute')] string $attribute, RecordTable $table, RecordCells $cells, WorkspaceCustomAttributes $attributes): JsonResponse
    {
        $found = $table->record($records, $record);
        Gate::authorize('view', $found);

        $linked = $attributes->forEntity($table->workspace(), $records->entity()->value)->firstWhere('id', $attribute);

        return response()->json($linked instanceof CustomAttribute ? $cells->linkedRecords($found, $linked) : []);
    }
}

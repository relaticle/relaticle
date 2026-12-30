<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\RecordPage;
use App\Services\Records\RecordActivity;
use App\Services\Records\RecordTable;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final readonly class RecordActivityController
{
    private const int LISTED = 20;

    public function index(#[RouteParameter('records')] RecordPage $records, Request $request, #[RouteParameter('record')] string $record, RecordTable $table, RecordActivity $activity): JsonResponse
    {
        $found = $table->record($records, $record);
        Gate::authorize('view', $found);

        return response()->json($activity->byWeek($found, max(self::LISTED, $request->integer('count'))));
    }
}
